#!/usr/bin/env python3
"""Checks accepting and rejecting suggestions and completed tasks: who may do it, what happens, and who learns about it.

usage: STREBER_PASSWORD=... python tests/decision_test.py [http://127.0.0.1:8080] [suggestions|comments|tasks]
The parts are independent of each other and can run at the same time.
"""
import os, sys, uuid
import security_test, smoke
from levels_test import CLIENT, OPEN, SUGGESTED, become, newest, send, start_session, token
from plan_test import links, page, plan, text, titles
from security_test import check, post
from smoke import first_id, request, submit
from visibility_test import level


def main():
    part = sys.argv[2] if len(sys.argv) > 2 else ''
    password, tag = uuid.uuid4().hex, uuid.uuid4().hex[:6]
    start_session('admin', 'admin', os.environ['STREBER_PASSWORD'])
    submit('index.php?go=projNew', project_name='Wahl' + tag)
    project = first_id(request('index.php?go=projList')[1], r'href=["\'](\d+)["\'][^>]*>[^<]*Wahl' + tag)
    people = {}
    for name, profile in (('pm', '2'), ('dev', '3'), ('customer', '6'), ('other', '6')):
        submit('index.php?go=personNew', person_name='%s %s' % (name, tag), person_nickname=name + tag, person_can_login='1', person_profile=profile,
               person_office_email='pat@example.test', person_password1=password, person_password2=password, assigned_prj=project)
        people[name] = first_id(request('index.php?go=personList')[1], r'href=["\'](\d+)["\'][^>]*>[^<]*%s %s' % (name, tag))
    for name in people: start_session(name, name + tag, password)

    def task(name, title, **values):
        become(name); send('taskNew&prj=' + project, 'task_name', task_name='%s %s' % (title, tag), **{'task_' + k: v for k, v in values.items()})
        become('admin')
        return first_id(request('index.php?go=search&search_query=%s+%s' % (title, tag))[1], r'href=["\'](\d+)["\'][^>]*>[^<]*%s %s' % (title, tag))

    def act(name, go, item, **values):
        become(name)
        return text(post(csrf_token=token(), go=go, item=item, **values)[1])

    def reject(name, item, reason):
        become(name)
        return text(send('decisionReject&item=' + item, 'decision_reason', decision_reason=reason) or '')

    if part in ('', 'suggestions'):
        good, bad = task('customer', 'Gut'), task('customer', 'Schlecht')
        check('pm finds both in the plan', titles('pm') == [('Decide', 'Gut'), ('Decide', 'Schlecht')])
        check('with links to decide', {'Accept', 'Reject'} <= links('pm', 'home') and {'Accept', 'Reject'} <= links('pm', 'taskView&tsk=' + good))
        for name in ('dev', 'customer', 'other'):
            check('%s can not accept' % name, 'Accept' not in links(name, 'taskView&tsk=' + good) and act(name, 'decisionAccept', good) and level('task', good) == SUGGESTED)
            check('%s can not reject' % name, reject(name, bad, 'nein') == '' and 'Gut' in str(titles('pm')) and 'Schlecht' in str(titles('pm')))
        check('accepting tells who sees it now', 'the team sees it' in act('pm', 'decisionAccept', good))
        check('the team gets it, other clients do not', level('task', good) == OPEN and 'Gut ' + tag in page('dev', 'projViewTasks&prj=' + project) and 'Gut ' + tag not in page('other', 'projViewTasks&prj=' + project))
        check('the author still sees it', 'Gut ' + tag in page('customer', 'projViewTasks&prj=' + project))
        check('it can not be decided twice', 'does not wait for a decision' in act('pm', 'decisionAccept', good))
        check('a rejection needs a reason', 'give a reason' in reject('pm', bad, ' ') and ('Decide', 'Schlecht') in titles('pm'))
        check('the form tells who can read the reason', 'customer ' + tag in text(page('pm', 'decisionReject&item=' + bad)))
        check('a rejection is confirmed', 'Rejected: Schlecht' in reject('pm', bad, 'Zu <b>teuer</b>'))
        check('nothing waits for pm', titles('pm') == [])
        check('the author learns it with the reason %s' % plan('customer'), titles('customer') == [('Rejected', 'Schlecht')] and 'Rejected' in str(plan('customer')))
        check('the reason is on the page, without html', 'Zu &lt;b&gt;teuer' in page('customer', 'taskView&tsk=' + bad))
        check('without the name of somebody the author can not see', 'pm ' + tag not in page('customer', 'taskView&tsk=' + bad))
        check('it leaves the plan after reading', titles('customer') == [])
        check('others do not see the rejected suggestion', all('Schlecht ' + tag not in page(n, 'taskView&tsk=' + bad) for n in ('dev', 'other')))

    if part in ('', 'comments'):
        good = task('customer', 'Farbe')
        act('pm', 'decisionAccept', good)
        become('customer'); send('taskView&tsk=' + good, 'comment_description', comment_name='Idee', comment_description='Mehr Farbe')
        idea = newest('comment', project, good)
        check('pm decides on comments', ('Decide', 'Farbe') in titles('pm') and 'Keep internal' in links('pm', 'home'))
        check('comments are not rejected like tasks', reject('pm', idea, 'x') == '')
        act('pm', 'decisionKeepInternal', idea)
        check('kept inside', titles('pm') == [] and 'Mehr Farbe' not in page('dev', 'taskView&tsk=' + good) and 'Mehr Farbe' in page('pm', 'taskView&tsk=' + good))
        become('customer'); send('taskView&tsk=' + good, 'comment_description', comment_name='Idee2', comment_description='Mehr Licht')
        act('pm', 'decisionAccept', newest('comment', project, good))
        check('accepted comments reach the team', titles('pm') == [] and 'Mehr Licht' in page('dev', 'taskView&tsk=' + good))

    if part in ('', 'tasks'):
        done = task('pm', 'Fertig', status='5', assign_to_0=people['dev'], pub_level=CLIENT)
        check('pm approves', titles('pm') == [('Approve', 'Fertig')] and {'Approve', 'Send back'} <= links('pm', 'home'))
        check('the developer can not approve the own work', act('dev', 'decisionAccept', done) and titles('pm') == [('Approve', 'Fertig')])
        check('it can be sent back', 'Sent back' in reject('pm', done, 'Der Test fehlt'))
        rows = plan('dev')
        check('the developer finds it with the reason', titles('dev') == [('Task', 'Fertig')] and 'Not finished yet' in str(rows) and 'Der Test fehlt' in page('dev', 'taskView&tsk=' + done))
        check('the client does not read the reason', 'Der Test fehlt' not in page('customer', 'taskView&tsk=' + done))
        second = task('pm', 'Zweites', status='5', assign_to_0=people['dev'])
        check('approving is confirmed', 'Approved: Zweites' in act('pm', 'decisionAccept', second) and titles('pm') == [])
        become('pm')
        check('a forged link does nothing', post(go='decisionAccept', item=task('customer', 'Falle'), csrf_token='x') and ('Decide', 'Falle') in titles('pm'))

    for problem, where in smoke.problems.items(): check('%s at %s' % (problem[:260], where), 'invalid task-id' in problem)
    print('%d failed' % security_test.failed)
    return 1 if security_test.failed else 0


if __name__ == '__main__':
    sys.stdout.reconfigure(encoding='utf-8', errors='replace')
    sys.exit(main())
