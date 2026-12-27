#!/usr/bin/env python3
"""Checks that "Your plan" shows what waits for a person, and that pages and buttons without use for them are hidden.

usage: STREBER_PASSWORD=... python tests/plan_test.py [http://127.0.0.1:8080]
"""
import datetime, html, os, re, sys, uuid
import security_test, smoke
from demo_data import date
from levels_test import become, send, start_session, token
from security_test import check, post
from smoke import first_id, login, request, submit

PRIVATE, SUGGESTED, INTERNAL, OPEN, CLIENT = range(1, 6)
NEW, STARTED, BLOCKED, DONE = '2', '3', '4', '5'


def text(body):
    return re.sub(r'\s+', ' ', html.unescape(re.sub(r'<[^>]+>', ' ', body))).strip()


def plan(name):
    """rows of the plan as (what to do, date, item, project), or the text of an empty plan"""
    become(name)
    block = re.search(r"class=\"block plan opened\".*?<!-- end", request('index.php?go=home&plan=all')[1], re.S).group()
    rows = [[text(c) for c in re.findall(r'<td.*?</td>', r, re.S)] for r in re.findall(r"<tr class='plan_.*?</tr>", block, re.S)]
    return rows or text(block)


def titles(name):
    rows = plan(name)
    return [] if isinstance(rows, str) else [(r[0], re.match(r'\S+ \w+', r[2]).group().split()[0]) for r in rows]


def page(name, go):
    become(name)
    return request('index.php?go=' + go)[1]


def links(name, go):
    """names of all links, to see which tabs and buttons are offered"""
    return {text(a).split('(')[0].strip() for a in re.findall(r'<a\b.*?</a>', page(name, go), re.S)}


def main():
    password, tag = uuid.uuid4().hex, uuid.uuid4().hex[:6]
    start_session('admin', 'admin', os.environ['STREBER_PASSWORD'])
    people = {}
    submit('index.php?go=projNew', project_name='Plan' + tag)
    project = first_id(request('index.php?go=projList')[1], r'href=["\'](\d+)["\'][^>]*>[^<]*Plan' + tag)
    for name, profile in (('pm', '2'), ('dev', '3'), ('customer', '6')):
        submit('index.php?go=personNew', person_name='%s %s' % (name, tag), person_nickname=name + tag, person_can_login='1', person_profile=profile,
               person_office_email='pat@example.test', person_password1=password, person_password2=password, assigned_prj=project)
        people[name] = first_id(request('index.php?go=personList')[1], r'href=["\'](\d+)["\'][^>]*>[^<]*%s %s' % (name, tag))
    for name in people: start_session(name, name + tag, password)

    def task(name, title, kind='taskNew', **values):
        become(name); send('%s&prj=%s' % (kind, project), 'task_name', task_name='%s %s' % (title, tag), **{'task_' + k: v for k, v in values.items()})
        become('admin'); body = request('index.php?go=search&search_query=%s+%s' % (title, tag))[1]
        return first_id(body, r'href=["\'](\d+)["\'][^>]*>[^<]*%s %s' % (title, tag))

    smoke.jar.clear()
    check('the login leads to the plan', 'Nothing waits for you.' in text(submit('index.php?go=loginForm', login_name='customer' + tag, login_password=password)))

    # nothing to do yet
    for name in people: check('the plan of %s is empty' % name, 'Nothing waits for you.' in plan(name))
    milestone = task('admin', 'Start', 'taskNewMilestone', planned_end_date=date(5), pub_level=CLIENT)
    check('an empty plan shows the next milestone', 'Next milestone: Start ' + tag in plan('customer'))

    # tasks in the order in which to do them
    dev = {'assign_to_0': people['dev'], 'status': STARTED}
    task('admin', 'Spaeter', **dev)
    task('admin', 'Dringend', prio='1', **dev)
    task('admin', 'Wartet', **dict(dev, status=BLOCKED, for_milestone=milestone))
    first = task('admin', 'Termin', for_milestone=milestone, **dev)
    task('admin', 'Fertiges', **dict(dev, status=DONE))
    task('admin', 'Heimlich', **dict(dev, pub_level=INTERNAL))
    task('admin', 'Fremd', status=STARTED)
    expected = [('Task', 'Termin'), ('Task', 'Dringend'), ('Task', 'Spaeter'), ('Blocked', 'Wartet')]
    check('dev sees own open tasks sorted by date and priority %s' % titles('dev'), titles('dev') == expected)
    check('the date comes from the milestone', re.search(r'\d', plan('dev')[0][1]))

    # decisions of the project manager
    check('pm approves completed tasks %s' % titles('pm'), titles('pm') == [('Approve', 'Fertiges')])
    wish = task('customer', 'Wunsch')
    check('pm decides on suggestions %s' % titles('pm'), titles('pm') == [('Decide', 'Wunsch'), ('Approve', 'Fertiges')])
    check('others do not see suggestions', titles('dev') == expected and titles('customer') == [])
    become('pm'); post(csrf_token=token(), go='itemsSetPubLevel', item=wish, item_pub_level=str(OPEN))
    check('an accepted suggestion leaves the plan', titles('pm') == [('Approve', 'Fertiges')])

    # questions
    public = task('admin', 'Frage', pub_level=CLIENT)
    become('pm'); body = send('taskView&tsk=' + public, 'request_feedback', request_feedback='customer' + tag, comment_name='Intern?')
    check('the author learns if a question can not be seen', 'can not see your comment' in text(body))
    become('pm'); send('taskView&tsk=' + public, 'request_feedback', request_feedback='customer%s, dev%s' % (tag, tag), comment_name='Welche Farbe?', comment_description='Bitte bis morgen', comment_pub_level=CLIENT)
    check('a question comes first %s' % titles('dev'), titles('dev') == [('Answer', 'Frage')] + expected)
    check('the customer is asked, too', titles('customer') == [('Answer', 'Frage')])
    check('the plan shows the question', 'Welche Farbe?' in str(plan('dev')) and 'Welche Farbe?' in str(plan('customer')))
    check('the filter for feedback finds it', 'Frage ' + tag in page('customer', 'homeTasks&preset=needs_feedback'))
    become('customer'); send('taskView&tsk=' + public, 'comment_description', comment_name='Blau', comment_description='Blau bitte')
    check('after the answer nothing waits for the customer', titles('customer') == [])
    become('dev'); post(csrf_token=token(), go='taskAddComment', task_id=public, text='Gruen')
    check('nor for dev', titles('dev') == expected)
    check('the filter for feedback is empty again', 'Frage ' + tag not in page('customer', 'homeTasks&preset=needs_feedback'))
    check('an answer of the customer waits for pm', ('Decide', 'Frage') in titles('pm'))

    internal = task('admin', 'Vertraulich', pub_level=INTERNAL)
    become('pm'); body = send('taskView&tsk=' + internal, 'request_feedback', request_feedback='dev' + tag, comment_name='Und?')
    check('asking somebody who can not see the task gives a warning', 'can not see this item' in text(body) and titles('dev') == expected)

    # closed projects do not wait
    become('admin'); send('projEdit&prj=' + project, 'project_name', project_status='8')
    check('closed projects are not in the plan', titles('dev') == [] and titles('pm') == [])
    become('admin'); send('projEdit&prj=' + project, 'project_name', project_status=STARTED)

    # tabs and buttons
    home, view, item = 'home', 'projView&prj=' + project, 'taskView&tsk=' + public
    useless = {home: {'Efforts', 'Time tracking', 'People', 'Companies'}, view: {'Efforts', 'Versions', 'Book effort'}, item: {'Edit', 'Move', 'Book Effort'}}
    for go, names in useless.items():
        shown = links('customer', go) & names
        check('customer does not get useless links at %s %s' % (go.split('&')[0], shown or ''), not shown)
        missing = names - links('dev', go) - {'People', 'Companies'}
        check('dev gets them at %s %s' % (go.split('&')[0], missing or ''), not missing)
    menu = lambda name: 'Status->Closed' in text(page(name, 'homeTasks'))
    check('only the team can close tasks in lists', menu('dev') and not menu('customer'))
    check('customer still sees tasks, milestones and files', {'Tasks', 'Milestones', 'Files', 'New task'} <= links('customer', view))
    check('admin gets everything', {'People', 'Companies'} <= links('admin', home))
    check('pages without tab still open', 'not available' in page('customer', 'personList'))
    become('pm'); send('effortNew&prj=' + project, 'effort_name', effort_name='Beratung ' + tag, effort_time_end_time='01:00', effort_pub_level=CLIENT)
    check('efforts published to the customer have a tab', 'Efforts' in links('customer', view) and 'Beratung' in page('customer', 'projViewEfforts&preset=all_efforts&prj=' + project))

    for problem, where in smoke.problems.items(): check('%s at %s' % (problem[:260], where), False)
    print('%d failed' % security_test.failed)
    return 1 if security_test.failed else 0


if __name__ == '__main__':
    sys.stdout.reconfigure(encoding='utf-8', errors='replace')
    sys.exit(main())
