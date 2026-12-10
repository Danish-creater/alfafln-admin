"""Turn ALfA_Integrated_Master_Database.xlsx into the two CSVs the admin imports:
schools-master.csv (Places > Schools > Import) and teachers-master.csv (Accounts > Import teachers),
plus teachers-not-loaded.csv listing records that cannot get a login."""
import csv, re, sys, collections, openpyxl
src, out = sys.argv[1], sys.argv[2]
wb = openpyxl.load_workbook(src, read_only=True, data_only=True)
def sheet(n):
    r = wb[n].iter_rows(values_only=True); h = next(r)
    return [dict(zip(h, x)) for x in r]
s = lambda v: '' if v is None else str(v).strip()
num = lambda v: str(int(v)) if isinstance(v, (int, float)) else (s(v) if s(v).isdigit() else '')

link = {}
for x in sheet('School implementation link'):
    link.setdefault(x['School ID'], x)

schools, code_of, seen = [], {}, set()
stats = collections.Counter()
for x in sheet('School Master'):
    sid, u = x['School ID'], s(x['UDISE code (format)'])
    note = []
    if re.fullmatch(r'\d{11}', u) and u not in seen:
        code = u; seen.add(u); stats['with UDISE'] += 1
    else:
        code = sid; stats['temporary code (School ID)'] += 1
        note.append('Temporary code: add the real UDISE')
    if x['Evidence status'] not in ('Supplied directory match',):
        note.append(x['Evidence status'])
    if s(x['Review']): note.append(s(x['Review']))
    code_of[sid] = code
    l = link.get(sid, {})
    head = s(x['DEVI head']) or s(x['Lucknow HT/Manager'])
    schools.append({
        'geography': s(l.get('Geography')), 'programme': s(l.get('Programme')),
        'state': s(x['State']), 'district': s(x['District']), 'block': s(x['Block']), 'cluster': s(x['DEVI cluster']),
        'school_name': s(x['School name']), 'udise_code': code, 'school_type': s(x['DEVI type']), 'head_teacher': head,
        'teachers': num(x['DEVI teacher count']) or num(x['Lucknow regular teachers']),
        'students_gr1_5': num(x['DEVI students Gr1-5']) or num(x['Lucknow enrolment 2023-24']),
        'note': ' · '.join(note)[:250],
    })

HEAD = re.compile(r'head|principal|\bhm\b|प्रधान', re.I)
teachers, skipped, used = [], [], {}
for x in sheet('Teacher Master'):
    mob = re.sub(r'\D', '', s(x['Normalized mobile']))[-10:]
    base = {'teacher_id': s(x['ALfA provisional teacher ID']), 'state': s(x['State']), 'district': s(x['District']),
            'block': s(x['Block']), 'school_name': s(x['School name']), 'name': s(x['Teacher name']), 'mobile': s(x['Mobile'])}
    if x['Mobile status'] != 'Valid format' or not re.fullmatch(r'[6-9]\d{9}', mob):
        skipped.append({**base, 'reason': f"No usable mobile ({x['Mobile status']})"}); continue
    if mob in used:
        skipped.append({**base, 'reason': f'Mobile already used by {used[mob]}'}); continue
    code = code_of.get(x['School ID'])
    if not code:
        skipped.append({**base, 'reason': 'Not linked to a school'}); continue
    used[mob] = base['teacher_id']
    email = s(x['Normalized email']) if s(x['Email status']).lower().startswith('valid') else ''
    teachers.append({'name': base['name'] or 'Teacher', 'mobile': mob, 'email': email,
                     'role': 'principal' if HEAD.search(s(x['Designation'])) else 'teacher',
                     'designation': s(x['Designation']), 'school_code': code, 'school_name': base['school_name'],
                     'district': base['district'], 'teacher_id': base['teacher_id']})

def write(name, rows):
    with open(f'{out}/{name}', 'w', newline='', encoding='utf-8-sig') as f:
        w = csv.DictWriter(f, fieldnames=list(rows[0])); w.writeheader(); w.writerows(rows)
write('schools-master.csv', schools); write('teachers-master.csv', teachers); write('teachers-not-loaded.csv', skipped)
print('schools', len(schools), dict(stats))
print('teachers', len(teachers), collections.Counter(t['role'] for t in teachers))
print('not loaded', len(skipped), collections.Counter(r['reason'].split(' (')[0].split(' by ')[0] for r in skipped))
