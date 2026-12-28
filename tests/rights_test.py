#!/usr/bin/env python3
"""Checks who is allowed to see and change what, with people of different profiles.

usage: STREBER_PASSWORD=... python tests/rights_test.py [http://127.0.0.1:8080]
"""
import html, os, re, sys, uuid
import smoke
from security_test import check, post, token, user
from smoke import first_id, jar, login, request, submit
import security_test

PRIVATE, INTERNAL, OPEN, CLIENT = '1', '3', '4', '5'
DEVELOPER, PM, CUSTOMER = '3', '2', '6'
LANGUAGES = ('de', 'fr', 'pl', 'pt-br', 'sk', 'no', 'sv', 'it', 'es', 'fi', 'ru', 'hu', 'zh_CN', 'en')


def find(kind, name):
    _, body = request('index.php?go=search&search_query=%s+%s' % (kind, name))
    return first_id(body, r'href=["\'](\d+)["\'][^>]*>[^<]*%s %s' % (kind, name))


def visible(page, text):
    """also expects that refused pages are no reason for an error"""
    before = dict(smoke.problems)
    body = html.unescape(request(page)[1])
    for problem in set(smoke.problems) - set(before): smoke.problems.pop(problem)
    return text in body


def main():
    admin_password, password, tag = os.environ['STREBER_PASSWORD'], uuid.uuid4().hex, uuid.uuid4().hex[:6]
    tasks, projects = {}, {}

    # without login
    jar.clear()
    for page in ('systemInfo', 'projList', 'personList', 'taskView&tsk=1', 'search&search_query=a'):
        check('login is required for ' + page, 'name="login_name"' in request('index.php?go=' + page)[1].replace("'", '"').replace('name=login_name', 'name="login_name"') and user() is None)

    login('admin', admin_password)
    for key in ('Offen', 'Geheim'):
        submit('index.php?go=projNew', project_name='%s %s' % (key, tag))
        projects[key] = first_id(request('index.php?go=projList')[1], r'href=["\'](\d+)["\'][^>]*>[^<]*%s %s' % (key, tag))
    for name, profile, project in (('dev', DEVELOPER, 'Offen'), ('pm', PM, 'Offen'), ('customer', CUSTOMER, 'Offen'), ('stranger', DEVELOPER, 'Geheim')):
        submit('index.php?go=personNew', person_name='%s %s' % (name, tag), person_nickname=name + tag, person_can_login='1', person_profile=profile,
               person_office_email='pat@example.test', person_password1=password, person_password2=password, assigned_prj=projects[project])
    for key, level in (('Privat', PRIVATE), ('Intern', INTERNAL), ('Normal', OPEN), ('Kunde', CLIENT)):
        submit('index.php?go=taskNew&prj=' + projects['Offen'], task_name='%s %s' % (key, tag), task_pub_level=level)
        tasks[key] = find(key, tag)

    # who can see which items
    pages = lambda key: ('taskView&tsk=' + tasks[key], 'projViewTasks&prj=' + projects['Offen'], 'search&search_query=%s+%s' % (key, tag),
                         'home', 'projView&prj=' + projects['Offen'], 'itemViewDiff&item=' + tasks[key], 'ajaxSearch&q=' + key)
    for name, allowed in (('dev', ('Normal', 'Kunde')), ('pm', ('Intern', 'Normal', 'Kunde')), ('customer', ('Kunde',)), ('stranger', ())):
        check(name + ' can login', login(name + tag, password) is not None)
        for key in tasks:
            title = '%s %s' % (key, tag)
            if key in allowed:
                check('%s sees %s' % (name, key), visible('index.php?go=' + pages(key)[0], title))
            else:
                # the search shows the search words
                shown = [p for p in pages(key) if visible('index.php?go=' + p, '>' + title if p.startswith('search') else title)]
                check('%s does not see %s %s' % (name, key, shown or ''), not shown)
        other = 'Offen' if name == 'stranger' else 'Geheim'
        check('%s does not see other projects' % name, not any(visible('index.php?go=' + p, '%s %s' % (other, tag)) for p in ('projList', 'projView&prj=' + projects[other], 'home')))
        if name == 'stranger':
            check('stranger does not see people of other projects', not visible('index.php?go=personList', 'customer ' + tag))

    # there is no time to propose for the first effort
    login('dev' + tag, password)
    form = smoke.Forms(); form.feed(request('index.php?go=effortNew&prj=' + projects['Offen'])[1])
    proposed = [f['fields']['effort_time_end_time'] for f in form.forms if 'effort_time_end_time' in f['fields']]
    check('first effort starts with an empty duration %s' % proposed, proposed == ['00:00'])

    # somebody works in two projects, others only see the efforts of their own project
    login('admin', admin_password)
    submit('index.php?go=personNew', person_name='both ' + tag, person_nickname='both' + tag, person_can_login='1', person_profile=DEVELOPER,
           person_office_email='pat@example.test', person_password1=password, person_password2=password, assigned_prj=projects['Offen'])
    both = find('both', tag); post(csrf_token=token(), go='projAddPersonSubmit', project=projects['Geheim'], person=both)
    login('both' + tag, password)
    for key in ('Offen', 'Geheim'):
        submit('index.php?go=effortNew&prj=' + projects[key], effort_name='Aufwand%s %s' % (key, tag))
    for name, allowed in (('both', ['Offen', 'Geheim']), ('dev', ['Offen']), ('stranger', ['Geheim'])):
        login(name + tag, password)
        seen = [key for key in ('Offen', 'Geheim') if visible('index.php?go=personViewEfforts&person=' + both, 'Aufwand%s %s' % (key, tag))]
        check('%s sees efforts of own projects %s' % (name, seen), seen == allowed)

    # mails, which fail if the server has no program to send them
    login('admin', admin_password)
    submit('index.php?go=personNew', person_name='nomail ' + tag, person_nickname='nomail' + tag, person_can_login='1', person_profile=DEVELOPER,
           person_notification_period='0', person_password1=password, person_password2=password, assigned_prj=projects['Offen'])
    complete = lambda **values: '</html>' in post(csrf_token=token(), **values)[1]
    check('notifying somebody without address is no error', complete(go='peopleFlushNotifications', person=find('nomail', tag)))
    body = post(csrf_token=token(), go='personSendActivation', person=both)[1]
    check('the result of sending a mail is shown', ('Activation mail has been sent' in body) != ('Failure sending mail' in body))
    check('own changes can be hidden', complete(go='personToggleFilterOwnChanges', person=both))
    check('editing a description can be cancelled', complete(go='taskEditDescriptionSubmit', task_id=tasks['Normal'], form_do_cancel='1'))

    # a member deletes tasks, the project manager reverts it
    login('dev' + tag, password); me = re.search(r"class='name' href=\"(\d+)\"", request('index.php?go=home')[1]).group(1)
    submit('index.php?go=taskNew&prj=' + projects['Offen'], task_name='Eigene ' + tag)
    own = find('Eigene', tag)
    listed = lambda title: visible('index.php?go=projViewTasks&prj=' + projects['Offen'], title + ' ' + tag)
    post(csrf_token=token(), go='tasksDelete', tsk=own)
    check('dev deletes a task', not listed('Eigene'))
    login('customer' + tag, password); post(csrf_token=token(), go='tasksDelete', tsk=tasks['Kunde'])
    check('customer can not delete tasks', listed('Kunde'))
    post(csrf_token=token(), go='personRevertChanges', person=me)
    login('stranger' + tag, password); post(csrf_token=token(), go='personRevertChanges', person=me)
    login('dev' + tag, password); post(csrf_token=token(), go='personRevertChanges', person=me)
    check('changes can only be reverted by project managers', not listed('Eigene'))
    login('pm' + tag, password); post(csrf_token=token(), go='personRevertChanges', person=me)
    check('pm reverts the changes', listed('Eigene'))

    # roles in a team can only be changed by managers of this project
    login('admin', admin_password)
    member = {}
    for key, name in (('Offen', 'dev'), ('Geheim', 'stranger')):
        body = request('index.php?go=projView&prj=' + projects[key])[1]
        for row in re.findall(r'<tr.*?(?=<tr|</table>)', body, re.S):
            box = re.search(r'projectpeople_(\d+)', row)
            if box and '%s %s' % (name, tag) in row: member[name] = box.group(1)
    role = lambda name: visible('index.php?go=projectPersonEdit&projectperson=' + member[name], '%s %s' % (name, tag)) and \
        re.search(r'name=.?person_profile.*?selected[^>]*>([^<]*)', request('index.php?go=projectPersonEdit&projectperson=' + member[name])[1], re.S).group(1).strip()
    before = role('stranger')
    login('pm' + tag, password)
    form = smoke.Forms(); form.feed(request('index.php?go=projectPersonEdit&projectperson=' + member['dev'])[1])
    fields = [f['fields'] for f in form.forms if 'person_profile' in f['fields']][0]
    for name, profile in (('dev', CUSTOMER), ('stranger', PM)):
        post(**dict({k: v or '' for k, v in fields.items()}, projectperson=member[name], person_profile=profile))
    login('admin', admin_password)
    check('pm changes roles in the own project', role('dev') != before)
    check('pm can not change roles in other projects', role('stranger') == before)

    # own settings
    login('pm' + tag, password)
    page = 'index.php?go=personEdit&person=' + re.search(r"class='name' href=\"(\d+)\"", request('index.php?go=home')[1]).group(1)
    submit(page, person_password1='one' + password, person_password2='two' + password)
    check('different passwords are not saved', login('pm' + tag, 'one' + password) is None and login('pm' + tag, password) is not None)
    for language in LANGUAGES:
        submit(page, person_language=language)
        for p in ('home', 'projViewTasks&prj=' + projects['Offen'], 'taskView&tsk=' + tasks['Normal'], 'taskNew&prj=' + projects['Offen']):
            body = request('index.php?go=' + p)[1]
            if '</html>' not in body: smoke.problems['incomplete page in language ' + language] = p

    for problem, where in smoke.problems.items(): check('%s at %s' % (problem[:260], where), False)
    print('%d failed' % security_test.failed)
    return 1 if security_test.failed else 0


if __name__ == '__main__':
    sys.stdout.reconfigure(encoding='utf-8', errors='replace')
    sys.exit(main())
