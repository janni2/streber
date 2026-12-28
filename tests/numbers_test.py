#!/usr/bin/env python3
"""Compares sums, progress and dates on the pages with values calculated by hand.

usage: STREBER_PASSWORD=... python tests/numbers_test.py [http://127.0.0.1:8080]
"""
import datetime, html, os, re, sys, uuid
import smoke
from rights_test import find
from security_test import check, post, token
from smoke import first_id, login, request, submit
import security_test

HOUR = 3600         # estimations are saved in seconds, a day has 10 hours (WORKHOURS_PER_DAY)


def text(page):
    """visible text and tooltips"""
    body = request('index.php?go=' + page)[1]
    body = re.sub(r'title=(["\'])(.*?)\1', r'>{\2}<x ', body)
    return re.sub(r'\s+', ' ', html.unescape(re.sub(r'<[^>]+>', ' ', body)))


def expect(name, page, *patterns):
    found = text(page)
    for p in patterns:
        ok = re.search(p, found) is not None
        near = re.search(re.split(r'[\\(\[.*+?{|]', p)[0].strip()[:30] or 'x', found)
        check('%s: %s%s' % (name, p, '' if ok else ' -- ' + (found[near.start():near.start() + 160] if near else 'nothing similar')), ok)


def main():
    password, tag = os.environ['STREBER_PASSWORD'], uuid.uuid4().hex[:6]

    # the user lives where it is another day than in Greenwich
    utc = datetime.datetime.now(datetime.timezone.utc).replace(tzinfo=None)
    zone = 12 if utc.hour >= 12 else -12
    now = utc + datetime.timedelta(hours=zone)
    login('admin', password)
    me = re.search(r"class='name' href=\"(\d+)\"", request('index.php?go=home')[1]).group(1)
    form = smoke.Forms(); form.feed(request('index.php?go=personEdit&person=' + me)[1])
    old_zone = [f['fields']['person_time_zone'] for f in form.forms if 'person_time_zone' in f['fields']][0]
    set_zone(zone)
    try:
        check_numbers(tag, now)
    finally:
        set_zone(old_zone)

    for problem, where in smoke.problems.items(): check('%s at %s' % (problem[:260], where), False)
    print('%d failed' % security_test.failed)
    return 1 if security_test.failed else 0


def set_zone(zone):
    login('admin', os.environ['STREBER_PASSWORD'])
    submit('index.php?go=personEdit&person=' + first_id(request('index.php?go=home')[1], r"class='name' href=\"(\d+)\""), person_time_zone=str(zone))
    login('admin', os.environ['STREBER_PASSWORD'])


def check_numbers(tag, now):
    submit('index.php?go=projNew', project_name='Zahlen ' + tag)
    project = first_id(request('index.php?go=projList')[1], r'href=["\'](\d+)["\'][^>]*>[^<]*Zahlen ' + tag)

    def item(name, page='taskNew', parent='', **values):
        submit('index.php?go=%s&prj=%s%s' % (page, project, parent and '&parent_task=' + parent), task_name='%s %s' % (name, tag),
               **{'task_' + k: str(v) for k, v in values.items()})
        return find(name, tag)

    def effort(name, task, **values):
        return submit('index.php?go=effortNew&parent_task=%s&prj=%s' % (task, project), effort_name='%s %s' % (name, tag), **{'effort_' + k: v for k, v in values.items()})

    def times(start, end, day=now):
        return dict(time_start_date=day.strftime('%Y-%m-%d'), time_start_time=start, time_end_date=day.strftime('%Y-%m-%d'), time_end_time=end)

    # progress of a milestone: 10 h are done, and half of 20 to 50 h. (30 + 60) / 2 - (20 + 35) / 2 = 17.5 h are left
    milestone = item('Ziel', 'taskNewMilestone', planned_end_date=(now + datetime.timedelta(days=3)).strftime('%Y-%m-%d'), planned_end_time='00:00')
    done = item('Fertig', estimated=10 * HOUR, for_milestone=milestone, status=5)
    expect('nothing is left', 'projViewMilestones&prj=' + project, r'Ziel %s (?!.*required).*0 closed / 0 open' % tag, '100% completed')
    half = item('Halb', estimated=20 * HOUR, estimated_max=50 * HOUR, for_milestone=milestone, completion=50)
    expect('milestone', 'projViewMilestones&prj=' + project, r'1\.8 days required', r'0 closed / 1 open', r'67% completed', r'\(3 days left\)')
    expect('current milestone', 'projView&prj=' + project, r'1 open 1 needs approval', r'67% completed')
    expect('task', 'taskView&tsk=' + half, r'Estimated 2 days \.\.\. 5 days', r'Completed 50%', r'Opened Today', r'Created {[^}]*} Today')
    expect('home', 'home', now.strftime(r'%A, %B ') + str(now.day) + r'(st|nd|rd|th)\b')

    # days left count from one midnight of the user to the next
    folder = item('Ordner', 'taskNewFolder')
    for name, days, time in (('Gestern', -1, '23:00'), ('Heute', 0, '00:00'), ('Abends', 0, '23:59'), ('Morgen', 1, '00:00'), ('Morgens', 1, '23:00'), ('Bald', 3, '12:00')):
        item(name, parent=folder, planned_end_date=(now + datetime.timedelta(days=days)).strftime('%Y-%m-%d'), planned_end_time=time)
    # the tooltip is right behind the start of the cell
    for name, due in (('Gestern', '1 days ?late'), ('Heute', 'Today'), ('Abends', 'Today'), ('Morgen', 'Tomorrow'), ('Morgens', 'Tomorrow'), ('Bald', '3 days ?remain')):
        expect('due date', 'taskView&tsk=' + folder, r'%s %s (?:- )?{[^}]*} %s' % (name, tag, due))
    # one done and one milestone are not open, 7 others are
    expect('open tasks', 'projList', r'Zahlen %s admin 7 ' % tag)

    # efforts: an empty start is not the year 0
    body = effort('Leer', half, time_start_date='', time_start_time='')
    check('an effort needs a start', 'is not a valid value for start time' in body)
    check('an effort without start is not saved', 'Leer ' + tag not in text('projViewEfforts&prj=' + project))
    start = 1790000000
    for name, end in (('Rueckwaerts', start - HOUR), ('Vorwaerts', start + 2 * HOUR)):
        post(csrf_token=token(), go='newEffortFromTimeTracking', effort_project_id=project, description='%s %s' % (name, tag),
             effort_start_seconds=start, effort_end_seconds=end, billing='1', productivity='3')
    found = text('projViewEfforts&prj=' + project)
    check('time tracking saves efforts', 'Vorwaerts ' + tag in found)
    check('time tracking refuses an end before the start', 'Rueckwaerts ' + tag not in found)
    for n in ('01', '02', '03'): effort('Kurz' + n, half, **times('10:00', '10:20'))
    effort('Ordner', folder, **times('08:00', '09:30'))
    expect('efforts', 'projViewEfforts&prj=' + project, r'5 effort\(s\) with 4\.5 hours')
    expect('efforts of project', 'projList', r'Zahlen %s admin 4\.5h' % tag)
    expect('efforts of task', 'taskView&tsk=' + half, r'Open effort 1 ')
    expect('efforts of folder', 'taskView&tsk=' + folder, r'Open effort 1\.5 ')
    body = request('index.php?go=projViewEfforts&prj=' + project)[1]
    ids = sorted(set(re.findall(r'efforts_(\d+)', body)))
    expect('sum is not rounded for each effort', 'effortViewMultiple&' + '&'.join('efforts_%s_chk=on' % i for i in ids), r'Number of efforts 5', r'Sum of efforts 4\.5 h', r'to {[^}]*} Today')
    # the graph starts at 8:00 (DAYGRAPH_START_HOUR) of the user
    row = [r for r in body.split('<tr') if 'Ordner ' + tag in r and 'pixel.gif' in r]
    widths = [int(w) for w in re.findall(r'width:(-?\d+)px', row[0])] if row else []
    check('day graph %s' % widths, len(widths) == 2 and widths[0] == 0 and widths[1] > 0)

    check_exports(tag)
    check_reminder(half, tag)


def check_exports(tag):
    """for a spread-sheet each effort is rounded up to 15 minutes"""
    set_zone('-12')      # durations must not move to the day before
    submit('index.php?go=projNew', project_name='Export ' + tag)
    project = first_id(request('index.php?go=projList')[1], r'href=["\'](\d+)["\'][^>]*>[^<]*Export ' + tag)
    for name, day, start, end, duration in (('Kurz', '2026-02-28', '23:00', '23:20', '0'), ('Dauer', '2026-02-01', '', '01:00', '1'),
                                            ('Folgemonat', '2026-03-01', '00:10', '02:10', '0'), ('</textarea><i>Frech', '2026-02-10', '12:00', '12:46', '0')):
        submit('index.php?go=effortNew&prj=' + project, effort_name='%s %s' % (name, tag), effort_as_duration=duration, effort_time_start_date=day,
               effort_time_start_time=start or '00:00', effort_time_end_date=day, effort_time_end_time=end)

    body = request('index.php?go=projViewEfforts&prj=' + project)[1]
    ids = sorted(set(re.findall(r'efforts_(\d+)', body)))
    page = request('index.php?go=effortShowAsCSV&' + '&'.join('efforts_%s_chk=on' % i for i in ids))[1]
    table = re.search(r'<textarea.*?>(.*?)</textarea>', page, re.S)
    lines = [html.unescape(line).split('\t') for line in table.group(1).strip().split('\n')[1:]] if table else []
    found = {line[3].replace(' ' + tag, ''): (line[0], line[1], line[4]) for line in lines if len(line) == 5}
    check('spread-sheet %s' % found, found == {'Kurz': ('2026-02-28', 'Sat', '0,50'), 'Dauer': ('2026-02-01', 'Sun', '1,00'),
                                               'Folgemonat': ('2026-03-01', 'Sun', '2,00'), '</textarea><i>Frech': ('2026-02-10', 'Tue', '1,00')})
    check('sum of the spread-sheet', 'Overall Duration:4.5h' in page)

    row = [re.sub(r'<[^>]+>|\s|&nbsp;', ' ', r) for r in body.split('<tr') if 'Dauer ' + tag in r]
    check('a duration belongs to its day', bool(row) and 'Feb 1, 2026' in row[0])

    for month, hours in (('2', '2,50'), ('3', '2,00'), ('4', None)):
        report = html.unescape(request('index.php?go=homeMonthlyReport&year=2026&month=' + month)[1])
        found = re.search(r'Export %s\t([\d,]*)' % tag, report)
        check('report of month %s: %s' % (month, found and found.group(1)), (found and found.group(1)) == hours)

    export = request('index.php?go=projViewEfforts&format=csv&prj=' + project)[1].strip().split('\n')
    columns = [line.strip().split(';') for line in export]
    check('all lines of the export have the same columns', len(columns) == 5 and '<input' not in export[-1] and len(set(map(len, columns))) == 1)
    exported = [dict(zip(columns[0], c)) for c in columns[1:]]
    times = {e.get('name', '').strip('"').replace(' ' + tag, ''): (e.get('time_start'), e.get('time_end')) for e in exported}
    check('times of the export %s' % times, times.get('Kurz') == ('2026-02-28 23:00:00', '2026-02-28 23:20:00') and times.get('Dauer') == ('2026-02-01 00:00:00', '2026-02-01 01:00:00'))


def check_reminder(task, tag):
    """nothing is sent, the list of bookmarks shows when it would be"""
    page = 'index.php?go=itemsAsBookmark&task=%s&csrf_token=%s' % (task, token())
    submit(page, notify_period='3')
    expect('reminder', 'homeBookmarks', r'Halb %s.{0,80}in 3 day\(s\)' % tag)
    # choosing another period starts it again, removing it stops the reminder
    submit(page, notify_period='0')
    check('no reminder without period', not re.search(r'Halb %s.{0,80}day\(s\)' % tag, text('homeBookmarks')))


if __name__ == '__main__':
    sys.stdout.reconfigure(encoding='utf-8', errors='replace')
    sys.exit(main())
