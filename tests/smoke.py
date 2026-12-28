#!/usr/bin/env python3
"""Smoke test: logs in, creates one item of each kind through the forms and visits all kinds of pages.

usage: STREBER_PASSWORD=... python tests/smoke.py [http://127.0.0.1:8080]
Use it with a development installation only, because it creates data. The pages are visited as admin and as a
new project member without special rights, because different queries check what is visible for them.
"""
import collections, concurrent.futures, html, http.cookiejar, os, re, sys, threading, time, uuid
import urllib.error, urllib.parse, urllib.request
from html.parser import HTMLParser

BASE = (sys.argv[1] if len(sys.argv) > 1 else 'http://127.0.0.1:8080').rstrip('/') + '/'
SKIP = re.compile(r'delete|remove|submit|logout|toggle|restore|revert|undo|SetPubLevel|markAll|flushNotif|Collapse|Expand|showLog', re.I)
UNESCAPED = re.compile(r'<x>|&amp;lt;x&amp;gt;')      # part of the names, see create_items()
BAD = re.compile(r'fatal error|Uncaught|A fatal error occured|Database exception|(?:WARNING|NOTICE|UNHANDLED ERROR): [^<\n]{5,}', re.I)
INLINE = re.compile(r'<script(?![^>]*\ssrc=)[^>]*>|<[a-z][^<>]*\son[a-z]+\s*=[^<>]*>|(?:href|src)=["\']?javascript:[^<>]*', re.I)   # blocked by the Content-Security-Policy
jar = http.cookiejar.CookieJar()
opener = urllib.request.build_opener(urllib.request.HTTPCookieProcessor(jar))
problems = collections.OrderedDict()
times = {}
lock = threading.Lock()


class Forms(HTMLParser):
    def __init__(self):
        super().__init__(); self.forms = []; self.select = None; self.area = None
    def handle_starttag(self, tag, attrs):
        a = {k: (v or '') for k, v in attrs}
        if tag == 'form':
            self.forms.append({'action': a.get('action', ''), 'fields': {}, 'files': []})
        if not self.forms: return
        f = self.forms[-1]['fields']; name = a.get('name')
        if tag == 'input' and name:
            kind = a.get('type', 'text').lower()
            if kind == 'file': self.forms[-1]['files'].append(name)
            elif kind in ('checkbox', 'radio'):
                if 'checked' in a: f[name] = a.get('value') or 'on'
            elif kind not in ('submit', 'button', 'image', 'reset'): f[name] = a.get('value', '')
        elif tag == 'select' and name: self.select = name; f.setdefault(name, None)
        elif tag == 'option' and self.select:
            if f[self.select] is None or 'selected' in a: f[self.select] = a.get('value', '')
        elif tag == 'textarea' and name: self.area = name; f[name] = ''
    def handle_endtag(self, tag):
        if tag == 'select': self.select = None
        if tag == 'textarea': self.area = None
    def handle_data(self, data):
        if self.area: self.forms[-1]['fields'][self.area] += data


def request(url, data=None, headers=None, label=None):
    label = label or url
    start = time.time()
    try:
        with opener.open(urllib.request.Request(urllib.parse.quote(urllib.parse.urljoin(BASE, url), safe="%/:=&?~#+!$,;'@()*[]"), data, headers or {}), timeout=60) as r:
            status, final, body, kind = r.status, r.geturl(), r.read().decode('utf-8', 'replace'), r.headers.get_content_type()
    except urllib.error.HTTPError as e:
        status, final, body, kind = e.code, url, e.read().decode('utf-8', 'replace'), e.headers.get_content_type()
    times[label] = time.time() - start
    found = ['HTTP %d' % status] if status >= 400 else []
    if 'javascript' not in kind: found += [html.unescape(re.sub(r'<[^>]+>', '', body[m.start():m.start() + 230])).split('\n')[0] for m in BAD.finditer(body)]
    if kind == 'text/html': found += ['wrong escaping: ' + body[max(0, m.start() - 80):m.end() + 20] for m in UNESCAPED.finditer(body)][:1]
    if kind == 'text/html' and '<html' in body and '</html>' not in body: found += ['the page stops before its end']
    if '<body' in body: found += ['inline script: ' + m.group()[:120] for m in INLINE.finditer(body)]
    with lock:
        for f in found: problems.setdefault(f, label)
    return final, body


def submit(page, expect=None, files=None, body=None, **values):
    if body is None: _, body = request(page)
    parser = Forms(); parser.feed(body)
    forms = [f for f in parser.forms if set(values) <= set(f['fields']) and (not files or f['files'])]
    if not forms:
        problems['form with %s not found' % list(values)] = page
        return ''
    form = forms[-1]
    fields = {k: v or '' for k, v in form['fields'].items()}; fields.update(values)
    if files:
        b = uuid.uuid4().hex; out = b''
        for k, v in fields.items(): out += ('--%s\r\nContent-Disposition: form-data; name="%s"\r\n\r\n%s\r\n' % (b, k, v)).encode()
        out += ('--%s\r\nContent-Disposition: form-data; name="%s"; filename="%s"\r\nContent-Type: text/plain\r\n\r\n' % (b, form['files'][0], files[0])).encode() + files[1] + b'\r\n--' + b.encode() + b'--\r\n'
        final, body = request(form['action'], out, {'Content-Type': 'multipart/form-data; boundary=' + b}, page + ' [submit]')
    else:
        final, body = request(form['action'], urllib.parse.urlencode(fields).encode(), None, page + ' [submit]')
    if expect and expect not in body:
        problems['"%s" not shown after submit' % expect] = page
    return body


def first_id(body, *patterns):
    for p in patterns:
        m = re.search(p, body)
        if m: return m.group(1)
    problems['no id found for %s' % patterns[0]] = '-'
    return '0'


def create_items(tag, password):
    text = "Es gibt Ümläute, 'quotes', \"double\" and C:\\path\\new.\n\n== Head ==\n* one\n* two"
    submit('index.php?go=companyNew', company_name='Firma ' + tag + ' <x>')
    submit('index.php?go=projNew', project_name='Projekt ' + tag + ' <x>')
    _, body = request('index.php?go=projList')
    pid = first_id(body, r'href=["\'](?:[^"\']*[=/])?(\d+)["\'][^>]*>[^<]*Projekt ' + tag)
    submit('index.php?go=personNew', person_name="Pat O'Neil " + tag + ' <x>', person_nickname='pat' + tag, person_can_login='1',
           person_office_email='pat@example.test', person_password1=password, person_password2=password, assigned_prj=pid)
    submit('index.php?go=taskNew&prj=' + pid, task_name='Aufgabe ' + tag + ' <x>', task_description=text + ' <x>')
    _, body = request('index.php?go=projViewTasks&prj=' + pid)
    tid = first_id(body, r"data-id='(\d+)'(?:(?!data-id).)*?Aufgabe " + tag)
    submit('index.php?go=commentNew&parent_task=%s&prj=%s' % (tid, pid), comment_name='Kommentar ' + tag + ' <x>', comment_description=text + ' <x>')
    submit('index.php?go=effortNew&parent_task=%s&prj=%s' % (tid, pid), effort_name='Aufwand ' + tag + ' <x>')
    submit('index.php?go=taskEdit&tsk=' + tid, task_description=text + ' <x>\n\nchanged')
    # links to names of tasks: two match, and one that does not exist
    submit('index.php?go=taskNew&prj=' + pid, task_name='Doppelt' + tag)
    submit('index.php?go=taskNew&prj=' + pid, task_name='Zweite ' + tag, task_short='Doppelt' + tag)
    submit('index.php?go=taskEdit&tsk=' + tid, task_description=text + ' <x>\n\nchanged [[Doppelt%s]] [[Fehlt & nirgends]]' % tag)
    _, body = request('index.php?go=taskView&tsk=' + tid)
    if '(2 identical)' not in body: problems['link to two matching tasks is wrong'] = 'taskView'
    link = re.search(r"href='([^']*new_name=Fehlt[^']*)'", body)
    if not link or 'value="Fehlt &amp; nirgends' not in request(html.unescape(link.group(1)))[1].replace("'", '"'): problems['link does not create a task with this name'] = 'taskView'
    # date fields send yyyy-mm-dd, dd.mm.yyyy has been used before
    for sent, day in (('2027-02-03', '2027-02-03'), ('Thu, 04.02.2027', '2027-02-04'), ('', '')):
        submit('index.php?go=taskEdit&tsk=' + tid, task_planned_end_date=sent, task_planned_end_time='08:05' if sent else '')
        form = Forms(); form.feed(request('index.php?go=taskEdit&tsk=' + tid)[1])
        saved = [(f['fields']['task_planned_end_date'], f['fields']['task_planned_end_time']) for f in form.forms if 'task_planned_end_date' in f['fields']]
        if saved != [(day, '08:05' if sent else '')]: problems['date "%s" has been saved as %s' % (sent, saved)] = 'taskEdit'
    # uploading shows a form to enter the details, which has to be submitted, too
    body = submit('index.php?go=taskView&tsk=' + tid, files=('note.txt', b'hello ' + tag.encode()), go='filesUpload')
    submit('fileEdit after upload', body=body, file_name='note' + tag + ' <x>')
    _, body = request('index.php?go=projViewFiles&prj=' + pid)
    fid = first_id(body, r'href=["\'](?:[^"\']*[=/])?(\d+)["\'][^>]*>[^<]*note' + tag)
    if request('index.php?go=fileDownload&file=' + fid)[1] != 'hello ' + tag: problems['downloaded file differs'] = fid
    _, body = request('index.php?go=taskView&tsk=' + tid)
    for expected in ('Ümläute', 'C:\\path\\new', 'changed', 'Kommentar ' + tag):
        if expected not in html.unescape(body): problems['task page does not show "%s"' % expected] = 'taskView'
    _, body = request('index.php?go=search&search_query=Aufg')
    if 'Aufgabe ' + tag not in body: problems['search does not find the task by prefix'] = 'search'
    if request('index.php?go=ajaxSearch&q=')[1] != '[]': problems['empty suggestions are no valid json'] = 'ajaxSearch'

    _, body = request('index.php?go=taskView&tsk=' + tid)
    if '1970' in body: problems['task page shows empty dates as 1970'] = 'taskView'
    for page, expected in (('personList', "Pat O'Neil " + tag), ('companyList', 'Firma ' + tag),
                           ('projViewFiles&prj=' + pid, 'note' + tag), ('projViewEfforts&prj=' + pid, 'Aufwand ' + tag)):
        _, body = request('index.php?go=' + page)
        if expected not in html.unescape(body): problems['"%s" has not been created' % expected] = page
    return ['index.php?go=home', 'index.php?go=projView&prj=' + pid, 'index.php?go=taskView&tsk=' + tid,
             'index.php?go=itemViewDiff&item=' + tid, 'index.php?go=systemInfo', 'index.php?go=projList', 'index.php?go=personList']


def login(name, password):
    jar.clear()
    submit('index.php?go=loginForm', login_name=name, login_password=password)
    _, body = request('index.php?go=home')
    return re.search(r"class='name'[^>]*>([^<]*)<", html.unescape(body))


def crawl(queue, seconds):
    deadline = time.time() + seconds
    seen, kinds, visited = set(queue), collections.Counter(), 0
    with concurrent.futures.ThreadPoolExecutor(6) as pool:
        while queue and time.time() < deadline:
            batch, queue = queue[:24], queue[24:]
            for url, (_, body) in zip(batch, pool.map(request, batch)):
                visited += 1
                for link in re.findall(r'href\s*=\s*["\']([^"\'#]+)', body):
                    link = html.unescape(link)
                    full = urllib.parse.urljoin(BASE, link)
                    if not full.startswith(BASE) or re.search(r'\.(css|js|ico|png|gif|jpe?g)(\?|$)', full): continue
                    params = urllib.parse.parse_qs(urllib.parse.urlparse(full).query)
                    go = params.get('go', ['item'])[0]
                    kind = (go, tuple(sorted(k for k in params if k != 'from')), params.get('preset', [''])[0])
                    if full in seen or SKIP.search(link) or kinds[kind] >= 3: continue
                    seen.add(full); kinds[kind] += 1; queue.append(full)
    print('  visited %d pages of %d different kinds, %d left' % (visited, len({k[0] for k in kinds}), len(queue)))


def check_without_login():
    """pages somebody can open who is not logged in, and that others lead to the login"""
    jar.clear()
    for page, shown in (('loginForm', 'login_name'), ('loginForgotPassword', 'login_name'), ('helpLicense', 'GNU'), ('error', '</html>'),
                        ('home', 'login_password'), ('taskView&tsk=1', 'login_password'), ('logout', 'login_password'),
                        ('activateAccount&tuid=wrong', 'login_password'), ('personEdit&tuid=wrong', 'login_password'), ('unknownPage', '</html>')):
        if shown not in request('index.php?go=' + page)[1]: problems['page without login does not show "%s"' % shown] = page
    submit('index.php?go=loginForm', 'login_password', login_name='nobody', login_password='wrong')
    submit('index.php?go=loginForgotPassword', 'login_password', login_name='nobody' + uuid.uuid4().hex)


def check_files():
    """all scripts and styles exist, and what the styles use"""
    pages = ('home', 'projList', 'homeTimetracking', 'taskNew', 'projViewTasks&prj=' + re.search(r'prj=(\d+)', ' '.join(times)).group(1))
    todo = {urllib.parse.urljoin(BASE, html.unescape(u)) for p in pages
            for u in re.findall(r'(?:src|href)=["\']([^"\']+\.(?:js|css)[^"\']*)', request('index.php?go=' + p)[1])}
    done = set()
    while todo - done:
        url = (todo - done).pop(); done.add(url)
        _, body = request(url)
        if '.css' in url:
            body = re.sub(r'/\*.*?\*/', '', body, flags=re.S)
            todo |= {urllib.parse.urljoin(url, u) for u in re.findall(r'url\(["\']?([^"\')]+)', body) if not u.startswith('data:')}
    print('  checked %d scripts, styles and images' % len(done))


def check_messages():
    """problems streber reports itself have to be on the page, otherwise this test would not see them"""
    request('index.php?x<y=1')
    if not [problems.pop(p) for p in list(problems) if 'maleformed key' in p]: problems['messages of trigger_error() are not shown'] = 'home'


def main():
    check_without_login()
    tag, password, seconds = uuid.uuid4().hex[:6], uuid.uuid4().hex, float(os.environ.get('SMOKE_SECONDS', 40)) / 2
    for name, secret, shown in (('admin', os.environ['STREBER_PASSWORD'], 'admin'), ('pat' + tag, password, "Pat O'Neil " + tag)):
        user = login(name, secret)
        if not user or shown not in user.group(1):
            problems['login as %s failed, page shows user "%s"' % (name, user and user.group(1))] = 'loginForm'
            break
        print('logged in as %s' % user.group(1))
        check_messages()
        queue = create_items(tag, password) if name == 'admin' else queue
        if name == 'admin': check_files()
        crawl(queue, seconds)
    for url, seconds in sorted(times.items(), key=lambda t: -t[1])[:3]: print('  %.2fs %s' % (seconds, url.replace(BASE, '')))
    for problem, where in problems.items(): print('- %s\n      at %s' % (problem[:260], where.replace(BASE, '')))
    print('%d problems' % len(problems))
    return 1 if problems else 0

if __name__ == '__main__':
    sys.stdout.reconfigure(encoding='utf-8', errors='replace')
    sys.exit(main())
