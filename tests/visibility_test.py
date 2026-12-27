#!/usr/bin/env python3
"""Checks that the layers are shown to the right people, that items can be moved out and back, and that
"Who sees what" tells the same as the pages the people really get.

usage: STREBER_PASSWORD=... python tests/visibility_test.py [http://127.0.0.1:8080]
"""
import html, os, re, sys, uuid
import security_test, smoke
from levels_test import CLIENT, CLIENT_EDIT, INTERNAL, OPEN, PRIVATE, SUGGESTED, become, form, newest, send, start_session, token
from plan_test import links, page, text
from security_test import check, post
from smoke import first_id, request, submit


def level(kind, item):
    """the badge at the page of the item, as seen by the admin"""
    body = page('admin', '%sView&%s=%s' % (kind, 'tsk' if kind == 'task' else kind, item))
    return int(re.search(r"<label>Layer</label>.*?class='layer layer_(\d)'", body, re.S).group(1))


def main():
    password, tag = uuid.uuid4().hex, uuid.uuid4().hex[:6]
    start_session('admin', 'admin', os.environ['STREBER_PASSWORD'])
    submit('index.php?go=projNew', project_name='Sicht' + tag)
    project = first_id(request('index.php?go=projList')[1], r'href=["\'](\d+)["\'][^>]*>[^<]*Sicht' + tag)
    people = {}
    for name, profile in (('pm', '2'), ('dev', '3'), ('customer', '6')):
        submit('index.php?go=personNew', person_name='%s %s' % (name, tag), person_nickname=name + tag, person_can_login='1', person_profile=profile,
               person_office_email='pat@example.test', person_password1=password, person_password2=password, assigned_prj=project)
        people[name] = first_id(request('index.php?go=personList')[1], r'href=["\'](\d+)["\'][^>]*>[^<]*%s %s' % (name, tag))
    submit('index.php?go=personNew', person_name='fremd ' + tag, person_nickname='fremd' + tag, person_office_email='pat@example.test')
    stranger = first_id(request('index.php?go=personList')[1], r'href=["\'](\d+)["\'][^>]*>[^<]*fremd ' + tag)
    for name in people: start_session(name, name + tag, password)

    def task(name, title, **values):
        become(name); send('taskNew&prj=' + project, 'task_name', task_name=title + tag, **{'task_' + k: v for k, v in values.items()})
        become('admin')
        return first_id(request('index.php?go=search&search_query=%s%s' % (title, tag))[1], r'href=["\'](\d+)["\'][^>]*>[^<]*' + title + tag)

    names = {PRIVATE: 'Privates', SUGGESTED: 'Vorschlag', INTERNAL: 'Internes', OPEN: 'Offenes', CLIENT: 'Kundiges', CLIENT_EDIT: 'Aenderbares'}
    tasks = {l: task('pm', title, pub_level=l) for l, title in names.items()}
    wish = task('customer', 'Wunsch')
    task('dev', 'Geheimes', pub_level=PRIVATE)
    become('pm')
    for title, l in (('Teamnotiz', OPEN), ('Kundennotiz', CLIENT)):
        send('taskView&tsk=' + tasks[CLIENT], 'comment_description', comment_name=title + tag, comment_description='x', comment_pub_level=l)
    titles = set(names.values()) | {'Wunsch', 'Teamnotiz', 'Kundennotiz'}

    # the overview has to match what people really see
    view = 'projViewVisibility&prj=' + project
    overview = page('pm', view)
    check('the overview does not show private tasks of others', 'Geheimes' + tag not in overview)
    columns = [text(c) for c in re.findall(r'<th class=seen.*?</th>', overview)]
    rows = {text(r).split(tag)[0].split(': ')[-1]: [('yes' in c) for c in re.findall(r"class='seen (\w+)'", r)] for r in re.findall(r"<tr><td class='visibility_item.*?</tr>", overview, re.S)}
    for name in people:
        become(name)
        items = dict({names[l]: i for l, i in tasks.items()}, Wunsch=wish)
        real = {t for t, i in items.items() if t + tag in request('index.php?go=taskView&tsk=' + i)[1]}
        real |= {t for t in ('Teamnotiz', 'Kundennotiz') if t + tag in request('index.php?go=taskView&tsk=' + tasks[CLIENT])[1]}
        marks = {t for t, seen in rows.items() if t in titles and seen[columns.index(name + tag)]}
        single = text(page('pm', view + '&person=' + people[name]))
        listed = {t for t in titles if t + tag in single}
        check('overview, view as and real pages are the same for %s %s %s %s' % (name, sorted(real), sorted(marks ^ real), sorted(listed ^ real)), real == marks == listed)
    for name in ('dev', 'customer'):
        check('%s has no overview' % name, 'Internes' + tag not in page(name, view) and 'Who sees what' not in links(name, 'projView&prj=' + project))
    check('pm has the tab', 'Who sees what' in links('pm', 'projView&prj=' + project))
    check('people outside the project can not be chosen', stranger and 'As seen by' not in page('pm', view + '&person=' + stranger))

    # the layer on pages and in lists
    badge = lambda l: "class='layer layer_%d'" % l
    for go in ('taskView&tsk=' + tasks[CLIENT], 'taskRenderDetailsViewResponse&tsk=' + tasks[CLIENT], 'projViewTasks&prj=' + project):
        kind = go.split('&')[0]
        check('pm sees the layer at ' + kind, badge(CLIENT) in page('pm', go))
        check('dev sees the layer at ' + kind, badge(CLIENT) in page('dev', go))
        check('the customer does not at ' + kind, badge(CLIENT) not in page('customer', go))
    check('the customer sees that a suggestion waits', badge(SUGGESTED) in page('customer', 'taskView&tsk=' + wish))
    body = page('pm', 'taskView&tsk=' + tasks[CLIENT])
    check('pm sees who can see it', re.search('Seen by.{0,80}customer' + tag, text(body)))
    check('dev and customer do not', all('Seen by' not in text(page(n, 'taskView&tsk=' + tasks[CLIENT])) for n in ('dev', 'customer')))
    moves = lambda name, item: 'itemsSetPubLevel' in page(name, 'taskView&tsk=' + item)
    check('only pm is offered to move', moves('pm', tasks[OPEN]) and not moves('dev', tasks[OPEN]) and not moves('customer', wish))
    hidden = task('pm', 'Blind', pub_level=INTERNAL, assign_to_0=people['dev'])
    check('a warning if the assigned person can not see the task', 'who can not see it' in text(page('pm', 'taskView&tsk=' + hidden)))

    # move with lists
    def move(name, go, *items):
        become(name)
        return text(post(csrf_token=token(), go=go, **{'tasks_%s_chk' % i: '1' for i in items})[1])
    layers = lambda: [level('task', i) for i in tasks.values()]
    for go in ('itemsMoveOut', 'itemsMoveBack'): move('customer', go, *tasks.values(), wish)
    check('customers can not move anything %s' % layers(), layers() == list(tasks) and level('task', wish) == SUGGESTED)
    move('dev', 'itemsMoveOut', *tasks.values())
    check('developers can not publish %s' % layers(), layers() == list(tasks))
    move('dev', 'itemsMoveBack', *tasks.values())
    check('but take things back into the team %s' % layers(), layers() == [PRIVATE, SUGGESTED, INTERNAL, OPEN, OPEN, OPEN])
    become('pm')
    for l in (CLIENT, CLIENT_EDIT): post(csrf_token=token(), go='itemsSetPubLevel', item=tasks[l], item_pub_level=str(l))
    message = move('pm', 'itemsMoveOut', tasks[INTERNAL], tasks[OPEN], tasks[CLIENT_EDIT])
    check('each item moves one layer out', [level('task', tasks[l]) for l in (INTERNAL, OPEN, CLIENT_EDIT)] == [OPEN, CLIENT, CLIENT_EDIT])
    check('the message tells who sees it now', 'the client sees it' in message and 'could not be moved' in message)
    move('pm', 'itemsMoveBack', tasks[INTERNAL], tasks[OPEN], tasks[CLIENT_EDIT])
    check('and back again', [level('task', tasks[l]) for l in (INTERNAL, OPEN, CLIENT_EDIT)] == [INTERNAL, OPEN, CLIENT])
    move('pm', 'itemsMoveBack', wish)
    check('what others wrote does not vanish', level('task', wish) == SUGGESTED)
    comment_level = lambda i: int(form('commentEdit&comment=' + i, 'comment_pub_level')['comment_pub_level'])
    comment = newest('comment', project, tasks[CLIENT])
    become('pm'); url = re.search(r'href=["\']([^"\']*itemsSetPubLevel[^"\']*item=%s&[^"\']*)' % comment, html.unescape(page('pm', 'taskView&tsk=' + tasks[CLIENT])))
    check('comments have a link to move them', url)
    if url:
        request(url.group(1)); check('the link moves the comment', comment_level(comment) in (OPEN, CLIENT_EDIT))

    # hidden tasks have been requested on purpose
    for problem, where in smoke.problems.items(): check('%s at %s' % (problem[:260], where), 'invalid task-id' in problem)
    print('%d failed' % security_test.failed)
    return 1 if security_test.failed else 0


if __name__ == '__main__':
    sys.stdout.reconfigure(encoding='utf-8', errors='replace')
    sys.exit(main())
