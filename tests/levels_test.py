#!/usr/bin/env python3
"""Checks on every way to save an item that nobody moves it to a layer (publication level) the profile does not allow.

usage: STREBER_PASSWORD=... python tests/levels_test.py [http://127.0.0.1:8080 [levels|forms|new]]

The parts are independent and can run at the same time, without a part all of them run.
"""
import concurrent.futures, os, re, sys, uuid
import smoke
from smoke import Forms, first_id, jar, login, request, submit
from security_test import check, post
import security_test

PRIVATE, SUGGESTED, INTERNAL, OPEN, CLIENT, CLIENT_EDIT = range(1, 7)
NOTHING = 127
# profile, edit, reduce, create: same as $g_user_profiles in config/conf.inc.php
PROFILES = {'pm': ('2', SUGGESTED, PRIVATE, CLIENT_EDIT), 'dev': ('3', OPEN, OPEN, OPEN),
            'customer': ('6', CLIENT_EDIT, NOTHING, SUGGESTED), 'trusted': ('7', CLIENT_EDIT, NOTHING, SUGGESTED)}
sessions, tokens = {}, {}


def start_session(name, login_name, password):
    login(login_name, password)
    sessions[name], tokens[name] = list(jar), security_test.token()


def become(name):
    """the login takes some time, so keep the cookies"""
    global current
    current = name
    jar.clear()
    for cookie in sessions[name]: jar.set_cookie(cookie)


def token():
    return tokens[current]


def form(page, field):
    parser = Forms(); parser.feed(request('index.php?go=' + page)[1])
    return next(({k: v or '' for k, v in f['fields'].items()} for f in parser.forms if field in f['fields']), None)


def send(page, field, **values):
    """submits a form with values it did not offer"""
    fields = form(page, field)
    if fields is None: return None
    fields.update({k: str(v) for k, v in values.items()})
    return post(**fields)[1]


def levels(kind, items):
    become('admin')
    with concurrent.futures.ThreadPoolExecutor(3) as pool: return list(pool.map(lambda i: read_level(kind, i), items))


def level(kind, item):
    become('admin')
    return read_level(kind, item)


def read_level(kind, item):
    return int(form('%sEdit&%s=%s' % (kind, 'tsk' if kind == 'task' else kind, item), kind + '_pub_level')[kind + '_pub_level'])


def set_level(name, items, new):
    become(name)
    post(csrf_token=token(), go='itemsSetPubLevel', item_pub_level=str(new), **{'items_%s_chk' % i: '1' for i in items})


def newest(kind, project, task):
    """admin sees all items of the project"""
    become('admin')
    page = {'task': 'projViewTasks&prj=' + project, 'comment': 'taskView&tsk=' + task,
            'effort': 'projViewEfforts&preset=all_efforts&prj=' + project, 'file': 'projViewFiles&prj=' + project}[kind]
    ids = re.findall({'task': r"data-id='(\d+)'", 'comment': r'commentsDelete(?:&amp;|&)comment=(\d+)'}.get(kind, kind + r's_(\d+)_chk'), request('index.php?go=' + page)[1])
    return max(ids, key=int, default=None)


def setup():
    admin_password, password, tag = os.environ['STREBER_PASSWORD'], uuid.uuid4().hex, uuid.uuid4().hex[:6]
    start_session('admin', 'admin', admin_password)
    submit('index.php?go=projNew', project_name='Zwiebel ' + tag)
    project = first_id(request('index.php?go=projList')[1], r'href=["\'](\d+)["\'][^>]*>[^<]*Zwiebel ' + tag)
    for name, (profile, *_) in PROFILES.items():
        submit('index.php?go=personNew', person_name='%s %s' % (name, tag), person_nickname=name + tag, person_can_login='1', person_profile=profile,
               person_office_email='pat@example.test', person_password1=password, person_password2=password, assigned_prj=project)
    tasks = {}
    for start in (PRIVATE, SUGGESTED, INTERNAL, OPEN, CLIENT, CLIENT_EDIT):
        submit('index.php?go=taskNew&prj=' + project, task_name='Stufe%d %s' % (start, tag), task_pub_level=str(start))
        tasks[start] = newest('task', project, '')
    for name in PROFILES:
        start_session(name, name + tag, password)
    return project, tag, tasks


def check_levels(project, tag, tasks):
    # every profile tries to move items of somebody else from each layer to each layer
    for name, (_, edit, reduce, create) in PROFILES.items():
        for new in range(PRIVATE, CLIENT_EDIT + 1):
            set_level(name, tasks.values(), new)
            wrong, moved = [], []
            for (start, task), now in zip(tasks.items(), levels('task', tasks.values())):
                expected = new if start >= edit and reduce <= new <= create else start
                if now != expected: wrong.append('%d->%d' % (start, now))
                if now != start: moved.append((start, task))
            for start, task in moved: set_level('admin', [task], start)
            check('%s moves items to level %d only where allowed %s' % (name, new, wrong or ''), not wrong)
    for new in (0, 7, 100, 101, 127):
        set_level('pm', [tasks[OPEN]], new)
        check('level %d is refused' % new, level('task', tasks[OPEN]) == OPEN)


def check_forms(project, tag, tasks):
    # forms of a developer, who may use open, but not publish to the client
    task = tasks[OPEN]
    become('dev'); send('taskEdit&tsk=' + task, 'task_name', task_pub_level=CLIENT)
    check('dev can not publish with the task form', level('task', task) == OPEN)
    become('dev'); send('taskEditMultiple&tsk=%s' % task, 'task_status', task_pub_level=CLIENT)
    check('dev can not publish with the form for several tasks', level('task', task) == OPEN)
    become('dev'); send('taskEdit&tsk=' + tasks[CLIENT], 'task_name', task_name='Umbenannt ' + tag)
    check('dev edits a published task without changing its level', level('task', tasks[CLIENT]) == CLIENT)
    become('pm'); send('taskEdit&tsk=' + task, 'task_name', task_pub_level=CLIENT)
    check('pm publishes with the task form', level('task', task) == CLIENT)
    set_level('admin', [task], OPEN)

    # another project: dev is a member of the first one only
    become('admin')
    people = request('index.php?go=projView&prj=' + project)[1]
    dev = first_id(people, r'href=["\'](\d+)["\'][^>]*>[^<]*dev ?' + tag)
    others = []
    for title in ('Mit', 'Ohne'):
        submit('index.php?go=projNew', project_name=title + tag)
        others.append(first_id(request('index.php?go=projList')[1], r'href=["\'](\d+)["\'][^>]*>[^<]*' + title + tag))
    post(csrf_token=token(), go='projAddPersonSubmit', project=others[0], **{'people_%s_chk' % dev: '1'})
    published = tasks[CLIENT]
    send('commentNew&prj=%s&parent_task=%s' % (project, published), 'comment_description', comment_name='K', comment_description='Text', comment_pub_level=CLIENT)
    comment = newest('comment', project, published)

    def move(target):
        become('dev'); post(csrf_token=token(), go='tasksMoveToFolder', target_prj=target, from_selection='1', **{'tasks_%s_chk' % published: '1'})
        become('admin'); return form('taskEdit&tsk=' + published, 'task_name')['task_project']
    check('dev can not move tasks to a project of others', move(others[1]) == project)
    check('the comments stay there, too', level('comment', comment) == CLIENT)
    check('dev moves a task to another own project', move(others[0]) == others[0])
    check('but does not publish it there', level('task', published) == OPEN)
    check('nor its comments', level('comment', comment) == OPEN)


def check_new(project, tag, tasks):
    for name, limit in (('dev', OPEN), ('customer', SUGGESTED), ('trusted', SUGGESTED), ('pm', CLIENT)):
        target = tasks[CLIENT]

        def created(what, kind, action):
            before = newest(kind, project, target); become(name); action(); item = newest(kind, project, target)
            now = level(kind, item) if item and item != before else None
            check('%s creates a %s up to level %d (%s)' % (name, what, limit, now), now == limit)
            return item

        created('task', 'task', lambda: send('taskNew&prj=' + project, 'task_name', task_name='Neu %s %s' % (name, tag), task_pub_level=CLIENT))
        comment = created('comment', 'comment', lambda: send('commentNew&prj=%s&parent_task=%s' % (project, target), 'comment_description', comment_name='K ' + tag, comment_description='Text', comment_pub_level=CLIENT))
        effort = created('effort', 'effort', lambda: send('effortNew&prj=' + project, 'effort_name', effort_name='E ' + tag, effort_time_end_time='01:00', effort_pub_level=CLIENT))

        def upload():
            body = submit('index.php?go=projViewFiles&prj=' + project, files=('a.txt', b'a'), go='filesUpload')
            parser = Forms(); parser.feed(body); fields = next(f['fields'] for f in parser.forms if 'file_name' in f['fields'])
            post(**dict({k: v or '' for k, v in fields.items()}, file_pub_level=str(CLIENT)))
        created('file', 'file', upload)
        if name == 'dev':
            for kind, item in (('comment', comment), ('effort', effort)):
                become(name); send('%sEdit&%s=%s' % (kind, kind, item), kind + '_name', **{kind + '_pub_level': CLIENT})
                check('dev can not publish own %s with its form' % kind, level(kind, item) == OPEN)

        # without a field for the level
        if limit < CLIENT:
            created('task with one click', 'task', lambda: post(csrf_token=token(), go='taskAjaxCreateNewTask', project_id=project, milestone_id='0', order_id='1', name='Schnell ' + tag))
            created('effort with the time tracking', 'effort', lambda: post(csrf_token=token(), go='newEffortFromTimeTracking', effort_project_id=project, effort_task_id=target, description='Z', effort_start_seconds='1700000000', effort_end_seconds='1700003600'))

    # comments of others
    become('pm'); send('commentNew&prj=%s&parent_task=%s' % (project, tasks[CLIENT]), 'comment_description', comment_name='Original', comment_description='Original ' + tag, comment_pub_level=CLIENT)
    comment = newest('comment', project, tasks[CLIENT])
    become('admin'); fields = form('commentEdit&comment=' + comment, 'comment_description')
    for name in ('customer', 'trusted'):
        become(name); post(**dict(fields, csrf_token=token(), comment_description='Fremd ' + tag))
        become('admin'); check('%s can not change comments of others' % name, 'Original ' + tag in form('commentEdit&comment=' + comment, 'comment_description')['comment_description'])
    become('dev'); send('commentEdit&comment=' + comment, 'comment_description', comment_name='Vom Entwickler')
    check('dev edits a published comment without changing its level', level('comment', comment) == CLIENT)


def main():
    part = sys.argv[2] if len(sys.argv) > 2 else None
    for name, checks in (('levels', check_levels), ('forms', check_forms), ('new', check_new)):
        if part in (None, name): checks(*setup())
    for problem, where in smoke.problems.items(): check('%s at %s' % (problem[:260], where), False)
    print('%d failed' % security_test.failed)
    return 1 if security_test.failed else 0


if __name__ == '__main__':
    sys.stdout.reconfigure(encoding='utf-8', errors='replace')
    sys.exit(main())
