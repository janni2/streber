#!/usr/bin/env python3
"""Starts the MCP server like an AI client does, and checks what an agent can read and suggest.

usage: STREBER_PASSWORD=... python tests/mcp_test.py [http://127.0.0.1:8080]
"""
import http.server, json, os, subprocess, sys, threading, uuid
import security_test, smoke
from levels_test import CLIENT, INTERNAL, OPEN, SUGGESTED, become, newest, send, start_session
from plan_test import page, titles
from security_test import check
from smoke import first_id, request, submit
from token_test import api, create
from visibility_test import level

SERVER = os.path.join(os.path.dirname(os.path.abspath(__file__)), '..', 'mcp', 'streber_mcp.py')
META = 'io.modelcontextprotocol/'


class Client:
    def __init__(self, token, url=None):
        env = dict(os.environ, STREBER_URL=url or smoke.BASE, STREBER_TOKEN=token)
        self.process = subprocess.Popen([sys.executable, SERVER], stdin=subprocess.PIPE, stdout=subprocess.PIPE, stderr=subprocess.PIPE, env=env)
        self.id = 0

    def raw(self, line):
        self.process.stdin.write(line.encode('utf-8') + b'\n'); self.process.stdin.flush()
        return json.loads(self.process.stdout.readline())

    def ask(self, method, **params):
        self.id += 1
        reply = self.raw(json.dumps(dict(jsonrpc='2.0', id=self.id, method=method, params=params), ensure_ascii=False))
        assert reply['id'] == self.id and reply['jsonrpc'] == '2.0', reply
        return reply

    def modern(self, method, version='2026-07-28', **params):
        return self.ask(method, _meta={META + 'protocolVersion': version, META + 'clientCapabilities': {}}, **params)

    def call(self, tool, **arguments):
        """returns the data, or the text of the error"""
        result = self.ask('tools/call', name=tool, arguments=arguments)['result']
        text = result['content'][0]['text']
        return text if result['isError'] else json.loads(text)

    def close(self):
        self.process.stdin.close(); code = self.process.wait(10)
        return code, self.process.stdout.read(), self.process.stderr.read()


def main():
    password, tag = uuid.uuid4().hex, uuid.uuid4().hex[:6]
    start_session('admin', 'admin', os.environ['STREBER_PASSWORD'])
    for name in ('Offen', 'Geheim'): submit('index.php?go=projNew', project_name=name + tag)
    listed = request('index.php?go=projList')[1]
    project, hidden = [first_id(listed, r'href=["\'](\d+)["\'][^>]*>[^<]*%s%s' % (n, tag)) for n in ('Offen', 'Geheim')]
    people = {}
    for name, profile in (('agent', '10'), ('pm', '2'), ('customer', '6')):
        submit('index.php?go=personNew', person_name='%s %s' % (name, tag), person_nickname=name + tag, person_can_login='1', person_profile=profile,
               person_office_email='pat@example.test', person_password1=password, person_password2=password, assigned_prj=project)
        people[name] = first_id(request('index.php?go=personList')[1], r'href=["\'](\d+)["\'][^>]*>[^<]*%s %s' % (name, tag))
    for name in people: start_session(name, name + tag, password)

    def task(name, title, prj=project, **values):
        become(name); send('taskNew&prj=' + prj, 'task_name', task_name='%s %s' % (title, tag), **{'task_' + k: v for k, v in values.items()})
        become('admin')
        return first_id(request('index.php?go=search&search_query=%s+%s' % (title, tag))[1], r'href=["\'](\d+)["\'][^>]*>[^<]*%s %s' % (title, tag))

    work = task('pm', 'Übersetzung', assign_to_0=people['agent'], pub_level=OPEN, description='Text mit "Zitat" & <b>Umlauten</b> äöü')
    inside = task('pm', 'Intern', pub_level=INTERNAL)
    other = task('admin', 'Fremd', hidden, pub_level=CLIENT)
    shown = task('pm', 'Kundensicht', pub_level=CLIENT)
    become('pm'); send('taskView&tsk=' + work, 'comment_description', comment_name='Frage', comment_description='Welche Sprache?', comment_pub_level=OPEN,
                       request_feedback='agent' + tag)
    become('pm'); send('taskView&tsk=' + work, 'comment_description', comment_name='Notiz', comment_description='Nur intern', comment_pub_level=INTERNAL)
    tokens = {name: create('admin', person) for name, person in people.items()}
    agent, pm, customer = [Client(tokens[n]) for n in ('agent', 'pm', 'customer')]

    # protocol until 2025
    hello = agent.ask('initialize', protocolVersion='2025-06-18', capabilities={}, clientInfo={'name': 'test', 'version': '1'})['result']
    check('it uses the version of the client', hello['protocolVersion'] == '2025-06-18' and 'tools' in hello['capabilities'] and hello['serverInfo']['name'] == 'streber')
    check('or the latest one with a session', agent.ask('initialize', protocolVersion='1999-01-01')['result']['protocolVersion'] == '2025-11-25')
    agent.process.stdin.write(b'{"jsonrpc":"2.0","method":"notifications/initialized"}\n')
    check('notifications are not answered, ping is', agent.ask('ping')['result'] == {})
    tools = agent.ask('tools/list')['result']['tools']
    check('tools have a schema and hints', len(tools) == 12 and all(t['inputSchema']['type'] == 'object' and t['description'] for t in tools))
    check('half of them write', [t['name'] for t in tools if not t['annotations']['readOnlyHint']] == ['suggest_task', 'add_comment', 'report_done', 'create_task', 'assign_task', 'decide_suggestion'])

    # protocol of 2026
    found = agent.modern('server/discover')['result']
    check('discover', '2026-07-28' in found['supportedVersions'] and found['resultType'] == 'complete' and {'ttlMs', 'cacheScope'} <= set(found))
    result = agent.modern('tools/list')['result']
    check('list with cache hints', result['tools'] == tools and result['resultType'] == 'complete' and {'ttlMs', 'cacheScope'} <= set(result))
    result = agent.modern('tools/call', name='list_projects', arguments={})['result']
    check('call', result['resultType'] == 'complete' and 'Offen' + tag in result['content'][0]['text'])
    error = agent.modern('tools/list', '2099-01-01')['error']
    check('an unknown version is refused', error['code'] == -32022 and error['data']['requested'] == '2099-01-01')

    # broken requests
    check('no json', agent.raw('{"x')['error']['code'] == -32700)
    check('no request', agent.raw('[1]')['error']['code'] == -32600)
    check('unknown method', agent.ask('resources/list')['error']['code'] == -32601)
    check('unknown tool', agent.ask('tools/call', name='delete_task', arguments={})['error']['code'] == -32602)
    check('wrong arguments are explained', 'project_id is missing' in agent.call('list_tasks') and 'integer' in agent.call('get_task', task_id='1 OR 1=1')
          and 'not known' in agent.call('get_my_plan', person=1) and 'one of' in agent.call('suggest_task', project_id=int(project), name='x', type='milestone'))

    # reading
    plan = agent.call('get_my_plan')['plan']
    check('the plan starts with the question %s' % plan, [e['todo'] for e in plan] == ['answer'] and 'Welche Sprache?' in plan[0]['question'])
    check('only own projects', [p['name'] for p in agent.call('list_projects')['projects']] == ['Offen' + tag])
    names = lambda c, **a: sorted(t['name'].split()[0] for t in c.call('list_tasks', project_id=int(project), **a)['tasks'])
    check('agent, pm and client see their layers', (names(agent), names(pm), names(customer)) == (['Kundensicht', 'Übersetzung'], ['Intern', 'Kundensicht', 'Übersetzung'], ['Kundensicht']))
    full = agent.call('get_task', task_id=int(work))
    check('a task with its text', full['description'] == 'Text mit "Zitat" & <b>Umlauten</b> äöü' and full['assigned'] == ['agent ' + tag])
    check('without internal comments', [c['text'] for c in full['comments']] == ['Welche Sprache?'])
    check('pm reads all comments', len(pm.call('get_task', task_id=int(work))['comments']) == 2)
    check('only the team sees layers', pm.call('get_task', task_id=int(work))['layer'] == 'open' and 'layer' not in full and 'layer' not in customer.call('get_task', task_id=int(shown)))
    for name, client, item in (('agent', agent, inside), ('agent', agent, other), ('customer', customer, work), ('agent', agent, 999999999), ('agent', agent, project)):
        check('%s can not read %s' % (name, item), 'no such task' in client.call('get_task', task_id=int(item)))
    check('nor list another project', 'no such project' in agent.call('list_tasks', project_id=int(hidden)))
    check('search finds words', [t['id'] for t in agent.call('search_tasks', query='Übersetz')['tasks']][:1] and int(work) in [t['id'] for t in agent.call('search_tasks', query='Übersetz')['tasks']])
    check('search hides the rest', agent.call('search_tasks', query=tag)['tasks'] is not None and not {int(inside), int(other)} & {t['id'] for q in ('Intern', 'Fremd') for t in agent.call('search_tasks', query=q)['tasks']})
    check('search survives quotes', isinstance(agent.call('search_tasks', query='\'"\\ ) OR 1=1 --'), dict))

    # writing
    idea = agent.call('suggest_task', project_id=int(project), name='Vorschlag ' + tag + ' <i>', description='Weil\nes "besser" ist', type='bug')
    check('a suggestion %s' % idea, idea['type'] == 'bug' and idea['layer'] == 'suggested' and level('task', str(idea['id'])) == SUGGESTED)
    check('waits for pm', ('Decide', 'Vorschlag') in titles('pm') and 'Vorschlag ' + tag + ' &lt;i&gt;' in page('pm', 'taskView&tsk=%d' % idea['id']))
    check('is not seen by the client', 'no such task' in customer.call('get_task', task_id=idea['id']))
    check('is remembered by the agent', agent.call('get_task', task_id=idea['id'])['description'] == 'Weil\nes "besser" ist')
    check('pm can only suggest with a token, too', pm.call('suggest_task', project_id=int(project), name='Auch ' + tag)['layer'] == 'suggested')
    comment = agent.call('add_comment', task_id=int(work), text='Deutsch, denke ich')
    check('an answer waits, too', comment['layer'] == 'suggested' and ('Decide', 'Übersetzung') in titles('pm'))
    check('the question is answered', [e['todo'] for e in agent.call('get_my_plan')['plan']] == ['task'])
    check('no task in another project', 'no such project' in agent.call('suggest_task', project_id=int(hidden), name='x'))
    check('no comment on hidden tasks', 'no such task' in agent.call('add_comment', task_id=int(inside), text='x'))
    check('no empty ones', 'name' in agent.call('suggest_task', project_id=int(project), name=' ') and 'text' in agent.call('add_comment', task_id=int(work), text=' '))
    check('writing needs post', api('apiSuggestTask&name=x&prj=' + project, tokens['agent'])[0] == 405)

    # connection
    code, out, err = agent.close()
    check('it stops with its client, and is quiet', (code, out, err) == (0, b'', b''))
    pm.close(); customer.close()
    wrong = Client('streber_' + '0' * 44); check('a wrong token is explained', 'invalid access token' in wrong.call('get_my_plan')); wrong.close()
    nobody = Client(tokens['agent'], 'http://127.0.0.1:9'); check('no connection is explained', 'can not be reached' in nobody.call('get_my_plan')); nobody.close()

    seen = []
    class Thief(http.server.BaseHTTPRequestHandler):
        def do_GET(self):
            seen.append(self.path)
            self.send_response(302); self.send_header('Location', '/stolen'); self.end_headers()
        def log_message(self, *args): pass
    thief = http.server.HTTPServer(('127.0.0.1', 0), Thief); threading.Thread(target=thief.serve_forever, daemon=True).start()
    moved = Client(tokens['agent'], 'http://127.0.0.1:%d' % thief.server_port); answer = moved.call('get_my_plan'); moved.close(); thief.shutdown()
    check('the token does not follow a redirect', 'HTTP 302' in answer and seen == ['/index.php?go=apiPlan'])

    for problem, where in smoke.problems.items(): check('%s at %s' % (problem[:260], where), 'invalid task-id' in problem)
    print('%d failed' % security_test.failed)
    return 1 if security_test.failed else 0


if __name__ == '__main__':
    sys.stdout.reconfigure(encoding='utf-8', errors='replace')
    sys.exit(main())
