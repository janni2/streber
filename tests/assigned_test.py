#!/usr/bin/env python3
"""Checks the view "only what is assigned to me" of the profiles External and Agent: Developer. Opens every page with the ids of
hidden items and looks for their names. Also reporting tasks as done, and the limit for suggestions of programs.

usage: STREBER_PASSWORD=... python tests/assigned_test.py [http://127.0.0.1:8080] [people|agents]
Both parts are independent and can run at the same time.
"""
import os, re, sys, time, uuid
import security_test, smoke
from levels_test import CLIENT, INTERNAL, OPEN, SUGGESTED, become, newest, send, start_session, token
from mcp_test import Client
from plan_test import links, page, plan, text, titles
from security_test import check, post
from smoke import first_id, request, submit
from token_test import create

HANDLES = os.path.join(os.path.dirname(os.path.abspath(__file__)), '..', 'src', 'pages', '_handles.inc.php')


def main(parts):
    password, tag = uuid.uuid4().hex, uuid.uuid4().hex[:6]
    start_session('admin', 'admin', os.environ['STREBER_PASSWORD'])
    submit('index.php?go=projNew', project_name='Haus' + tag)
    project = first_id(request('index.php?go=projList')[1], r'href=["\'](\d+)["\'][^>]*>[^<]*Haus' + tag)
    people = {}
    for name, profile in (('pm', '2'), ('ext', '13'), ('bot', '11'), ('tester', '12')):
        submit('index.php?go=personNew', person_name='%s %s' % (name, tag), person_nickname=name + tag, person_can_login='1', person_profile=profile,
               person_office_email='pat@example.test', person_password1=password, person_password2=password, assigned_prj=project)
        people[name] = first_id(request('index.php?go=personList')[1], r'href=["\'](\d+)["\'][^>]*>[^<]*%s %s' % (name, tag))
    for name in people: start_session(name, name + tag, password)

    def task(name, title, go='taskNew', **values):
        become(name); send(go + '&prj=' + project, 'task_name', task_name='%s %s' % (title, tag), task_description='Text' + title + tag,
                           **{'task_' + k: v for k, v in values.items()})
        become('admin')
        return first_id(request('index.php?go=search&search_query=%s+%s' % (title, tag))[1], r'href=["\'](\d+)["\'][^>]*>[^<]*%s %s' % (title, tag))

    def comment(name, item, title, level):
        become(name); send('taskView&tsk=' + item, 'comment_description', comment_name=title + tag, comment_description='Text' + title + tag, comment_pub_level=level)
        return newest('comment', project, item)

    def attach(item, title):
        become('pm')
        body = submit('index.php?go=taskView&tsk=' + item, files=(title + tag + '.txt', ('Text' + title + tag).encode()), go='filesUpload')
        submit('upload', body=body, file_name=title + tag)
        become('admin'); return first_id(request('index.php?go=projViewFiles&prj=' + project)[1], r'href=["\'](?:[^"\']*[=/])?(\d+)["\'][^>]*>[^<]*' + title + tag)

    goal = task('pm', 'Etappe', 'taskNewMilestone', pub_level=OPEN)
    late = task('pm', 'Spaeter', 'taskNewMilestone', pub_level=OPEN)
    mine = task('pm', 'Meine', pub_level=OPEN, assign_to_0=people['ext'], for_milestone=goal)
    bots = task('pm', 'Roboter', pub_level=OPEN, assign_to_0=people['bot'])
    other = task('pm', 'Andere', pub_level=CLIENT, for_milestone=late)
    inside = task('pm', 'Intern', pub_level=INTERNAL, assign_to_0=people['ext'])
    note, hint = comment('pm', mine, 'Hinweis', OPEN), comment('pm', mine, 'Leise', INTERNAL)
    talk, scheme = comment('pm', other, 'Gerede', CLIENT), attach(mine, 'Plan')
    secret_file = attach(other, 'Akte')
    become('pm'); send('effortNew&parent_task=%s&prj=%s' % (mine, project), 'effort_name', effort_name='Stunden' + tag)
    effort = newest('effort', project, mine)
    hidden = ['Spaeter', 'Andere', 'Intern', 'Leise', 'Gerede', 'Akte', 'Stunden', 'Roboter']
    check('everything has been created', '0' not in (goal, late, mine, bots, other, inside, scheme, secret_file) and all((note, hint, talk, effort)))

    if 'people' in parts:
        # what is meant for them
        body = page('ext', 'taskView&tsk=' + mine)
        check('the task with comment and file', all(t in body for t in ('Meine ' + tag, 'TextMeine' + tag, 'TextHinweis' + tag, 'Plan' + tag)))
        check('its milestone', 'Etappe ' + tag in page('ext', 'taskView&tsk=' + goal))
        check('the file can be loaded', 'TextPlan' + tag in page('ext', 'fileDownload&file=' + scheme))
        check('the plan', titles('ext') == [('Task', 'Meine')])
        check('the list of tasks', 'Meine ' + tag in page('ext', 'projViewTasks&prj=' + project))

        # and nothing else, on every page
        source = open(HANDLES, encoding='utf-8').read()
        pages = [i for i in re.findall(r"new PageHandle(?:Form)?\(array\(\s*'id'\s*=>\s*'(\w+)'", source) if not i.startswith(('api', 'login', 'logout', 'activate')) and 'elete' not in i]
        become('ext'); leaks, count = {}, 0
        for ids in ((other, talk, secret_file), (inside, hint, secret_file), (late, talk, secret_file), (bots, hint, secret_file)):
            params = '&prj=%s&tsk=%s&task=%s&parent_task=%s&comment=%s&file=%s&item=%s&effort=%s&person=%s&id=%s' % (
                project, ids[0], ids[0], ids[0], ids[1], ids[2], ids[0], effort, people['pm'], ids[0])
            for go in pages if ids[0] == other else ['itemView', 'itemViewDiff', 'taskView', 'taskEdit', 'taskViewEfforts', 'taskViewAsDocu', 'commentView', 'commentEdit', 'taskRenderDetailsViewResponse', 'home']:
                body = request('index.php?go=' + go + params)[1]; count += 1
                for t in hidden:
                    if t + tag in body or t + ' ' + tag in body: leaks.setdefault(t, set()).add(go)
        check('%d pages show nothing hidden %s' % (count, leaks), len(pages) > 60 and not leaks)
        smoke.problems.clear()          # wrong ids lead to error messages, smoke.py checks pages with right ones
        for word in hidden:
            found = page('ext', 'search&search_query=%s' % word)
            check('search does not find %s' % word, word + ' ' + tag not in found and word + tag not in found)
        overview = page('pm', 'projViewVisibility&prj=%s&person=%s' % (project, people['ext']))
        check('"Who sees what" tells the same', all(t in overview for t in ('Meine ' + tag, 'Etappe ' + tag, 'Hinweis' + tag)) and not any(t + ' ' + tag in overview or t + tag in overview for t in hidden if t != 'Stunden'))
        check('the warning for an internal task is shown', 'can not see it' in text(page('pm', 'taskView&tsk=' + inside)))
        check('the tester sees what clients see', 'Andere ' + tag in page('tester', 'taskView&tsk=' + other) and 'Meine ' + tag not in page('tester', 'taskView&tsk=' + mine))

        # attaching files. Two people upload a file with the same name at the same time
        upload = lambda item, content: submit('index.php?go=taskView&tsk=' + item, files=('IMG_1.jpg', content.encode()), go='filesUpload')
        become('ext'); first = upload(mine, 'Foto von ext')
        become('pm'); second = upload(mine, 'Foto von pm')
        become('ext'); submit('upload', body=first, file_name='Foto1' + tag)
        become('pm'); submit('upload', body=second, file_name='Foto2' + tag)
        become('admin'); listing = request('index.php?go=projViewFiles&prj=' + project)[1]
        photos = [first_id(listing, r'href=["\'](?:[^"\']*[=/])?(\d+)["\'][^>]*>[^<]*Foto%d%s' % (i, tag)) for i in (1, 2)]
        check('they can attach files', page('ext', 'fileDownload&file=' + photos[0]) == 'Foto von ext')
        check('and nobody gets the file of somebody else', page('pm', 'fileDownload&file=' + photos[1]) == 'Foto von pm')
        check('the file is a suggestion', 'Foto1' + tag in str(plan('pm')) and 'Foto1' + tag not in page('tester', 'projViewFiles&prj=' + project))
        become('pm'); post(csrf_token=token(), go='decisionAccept', item=photos[0])
        check('which can be accepted', 'Foto1' + tag not in str(plan('pm')) and 'Foto1' + tag in page('ext', 'taskView&tsk=' + mine))
        check('no upload at other tasks', 'name="userfile"' in page('ext', 'taskView&tsk=' + mine) and 'name="userfile"' not in page('tester', 'taskView&tsk=' + other))
        for name, item in (('tester', other), ('ext', other), ('ext', goal)):
            become(name); form = smoke.Forms(); form.feed(upload(mine, 'Falsch') if name == 'ext' else submit('index.php?go=projViewFiles&prj=' + project, files=('a.txt', b'x'), go='filesUpload'))
            fields = next(({k: v or '' for k, v in f['fields'].items()} for f in form.forms if 'file_name' in f['fields']), None)
            if not fields: check('upload form for ' + name, False); continue
            post(**dict(fields, file_parent_item=item, file_name='Falsch' + tag))
            # the checksum of another form is valid, too
            form = smoke.Forms(); form.feed(request('index.php?go=taskNew&prj=' + project)[1])
            foreign = next({k: v or '' for k, v in f['fields'].items()} for f in form.forms if 'hidden_crc' in f['fields'])
            post(**dict(dict(fields, **foreign), go=fields['go'], file_parent_item=item, file_name='Falsch' + tag))
        check('a changed form does not help', 'Falsch' + tag not in page('admin', 'projViewFiles&prj=' + project))

        # own suggestions
        wish = task('ext', 'Wunsch', pub_level=CLIENT)
        check('they can suggest', ('Decide', 'Wunsch') in titles('pm') and 'Wunsch ' + tag in page('ext', 'taskView&tsk=' + wish))
        time.sleep(1.1)                 # streber compares full seconds to know what has changed since the last visit
        become('pm'); send('decisionReject&item=' + wish, 'decision_reason', decision_reason='Kein Geld')
        check('and read why it was rejected', ('Rejected', 'Wunsch') in titles('ext') and 'Kein Geld' in page('ext', 'taskView&tsk=' + wish))

        # the form offers only what will be saved
        for name, want in (('ext', {'1', '2'}), ('pm', {'1', '2', '3', '4', '5', '6'})):
            levels = re.search(r"<select[^>]*comment_pub_level.*?</select>", page(name, 'taskView&tsk=' + mine), re.S).group()
            check('levels for a comment of ' + name, set(re.findall(r'value=["\']?(\d+)', levels)) == want and re.search(r'selected[^>]*>[^<]*(\w+)', levels))

        # reporting
        check('they can not edit', 'Edit' not in links('ext', 'taskView&tsk=' + mine))
        check('but report', 'Report as done' in links('ext', 'taskView&tsk=' + mine) and 'Report as done' in links('ext', 'home') and 'Report as done' not in links('pm', 'taskView&tsk=' + mine))
        for item in (other, inside, goal, bots):
            become('ext'); post(csrf_token=token(), go='taskReportDone', tsk=item)
        check('only their own open tasks', titles('pm') == [])
        become('ext'); post(csrf_token=token(), go='taskReportDone', tsk=mine)
        check('pm approves', titles('pm') == [('Approve', 'Meine')] and titles('ext') == [])
        become('pm'); send('decisionReject&item=' + mine, 'decision_reason', decision_reason='Tests fehlen')
        check('or sends it back with a reason', titles('ext') == [('Task', 'Meine')] and 'Tests fehlen' in page('ext', 'taskView&tsk=' + mine))

        # taking it away
        become('admin'); submit('index.php?go=taskEdit&tsk=' + mine, **{'task_assigned_to_' + people['ext']: '0'})
        check('without the task it is hidden again', 'Meine ' + tag not in page('ext', 'taskView&tsk=' + mine) and 'Etappe ' + tag not in page('ext', 'taskView&tsk=' + goal))
        check('together with comments and files', 'Hinweis' + tag not in page('ext', 'commentView&comment=' + str(note)) and 'TextPlan' + tag not in page('ext', 'fileDownload&file=' + scheme))

    if 'agents' in parts:
        # the same for an agent
        bot = Client(create('admin', people['bot']))
        names = lambda r: sorted(t['name'].split()[0] for t in r['tasks'])
        check('the agent lists its tasks', names(bot.call('list_tasks', project_id=int(project))) == ['Roboter'])
        check('and finds nothing else', names(bot.call('search_tasks', query=tag)) in ([], ['Roboter']) and not bot.call('search_tasks', query='Andere')['tasks'])
        check('nor opens it', all('no such task' in bot.call('get_task', task_id=int(i)) for i in (other, inside, mine, goal, late)))
        check('it can not report other tasks', all(isinstance(bot.call('report_done', task_id=int(i)), str) for i in (other, mine)))
        check('it reports its own', bot.call('report_done', task_id=int(bots), text='Alle Tests sind gruen')['status'] == 'done?' and ('Approve', 'Roboter') in titles('pm'))
        check('once', isinstance(bot.call('report_done', task_id=int(bots)), str) and bot.call('get_my_plan')['plan'] == [])
        answers = [bot.call('suggest_task', project_id=int(project), name='Idee%d %s' % (i, tag)) for i in range(11)]
        check('after ten open suggestions it has to wait', [isinstance(a, dict) for a in answers] == [True] * 9 + [False] * 2 and 'wait for a decision' in answers[-1])
        check('also with comments', 'wait for a decision' in bot.call('add_comment', task_id=int(bots), text='x'))
        again = task('pm', 'Nochmal', pub_level=OPEN, assign_to_0=people['bot'])
        check('but can still report', bot.call('report_done', task_id=int(again), text='fertig')['status'] == 'done?')
        become('pm')
        for a in answers[:3]: post(csrf_token=token(), go='decisionAccept', item=a['id'])
        check('until somebody has decided', isinstance(bot.call('suggest_task', project_id=int(project), name='Neu ' + tag), dict))
        bot.close()

    for problem, where in smoke.problems.items(): check('%s at %s' % (problem[:260], where), re.search(r'invalid (task|comment)-id', problem))
    print('%d failed' % security_test.failed)
    return 1 if security_test.failed else 0


if __name__ == '__main__':
    sys.stdout.reconfigure(encoding='utf-8', errors='replace')
    sys.exit(main(sys.argv[2:] or ['people', 'agents']))
