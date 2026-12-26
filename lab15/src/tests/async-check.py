
"""Integration, recovery and benchmark. Run against a freshly reset demo database."""
import argparse, json, os, subprocess, time
from pathlib import Path
from urllib.request import Request, urlopen
from urllib.error import HTTPError
from statistics import mean

parser = argparse.ArgumentParser()
parser.add_argument('--url', default='http://127.0.0.1:8000')
parser.add_argument('--php', default='php')
parser.add_argument('--redis-cli', default='redis-cli')
parser.add_argument('--output', type=Path, required=True)
args = parser.parse_args()
out = args.output.resolve()
out.mkdir(parents=True, exist_ok=True)
root = Path(__file__).resolve().parents[1]
prefix = 'ritm14q:queue:default'
redis_args = [args.redis_cli, '-h', os.getenv('REDIS_HOST','127.0.0.1'), '-p', os.getenv('REDIS_PORT','6379'), '--raw']
results = []

def command(*cmd, raw=False, data=None):
    result = subprocess.run(cmd, cwd=root, check=True, input=data, capture_output=True)
    return result.stdout if raw else result.stdout.decode('utf-8')

def php(*values):
    return command(args.php, *values)

def redis(*values, **options):
    return command(*redis_args, *values, **options)

def request(method, path, token=None, data=None, sync=False):
    headers = {'Content-Type':'application/json'}
    if token: headers['Authorization'] = 'Bearer ' + token
    if sync: headers['X-Queue-Mode'] = 'sync'
    req = Request(args.url + path, None if data is None else json.dumps(data).encode(), headers, method=method)
    start = time.perf_counter()
    try:
        response = urlopen(req, timeout=12)
    except HTTPError as error:
        response = error
    with response:
        return response.status, response.headers, response.read(), (time.perf_counter()-start)*1000

def body(response):
    return json.loads(response[2])

def check(label, ok):
    assert ok, label
    results.append('PASS '+label)
    print(results[-1], flush=True)

def save(name, value):
    (out/(name+'.txt')).write_text(value, encoding='utf-8')

def login(role):
    result=request('POST','/api/auth/login',data={'email':role+'@ritm.test','password':'123456'})
    assert result[0]==200, result[2]
    return body(result)['token']

def background(*flags):
    return subprocess.Popen([args.php,'bin/worker.php',*flags],cwd=root,stdout=subprocess.PIPE,stderr=subprocess.STDOUT)

def finish(process, timeout=40):
    log = process.communicate(timeout=timeout)[0].decode('utf-8')
    assert process.returncode == 0, log
    return log

def state():
    return body(request('GET','/api/queue/stats',admin))

def change(status, sync=False):
    return request('PATCH','/api/classes/2',admin,{'status':status},sync)

save('queue-check', php('bin/queue-check.php'))
admin, trainer = login('admin'),login('trainer')
check('Тренеру недоступна статистика очередей',request('GET','/api/queue/stats',trainer)[0]==403)
same=change('active')
check('Неизменный статус не создаёт задачу',same[0]==200 and not same[1].get('X-Job-Id'))
changed=change('done')
job=changed[1].get('X-Job-Id')
raw=redis('LINDEX',prefix,'0',raw=True).rstrip(b'\r\n')
check('PATCH возвращает X-Job-Id и задача лежит в Redis',changed[0]==200 and json.loads(raw)['id']==job)
before=body(request('GET','/api/notifications',trainer))
check('Без воркера уведомление ожидает',not before and state()['default']['waiting']==1)
worker_log=php('bin/worker.php','--until-empty')
after=body(request('GET','/api/notifications',trainer))
check('Воркер доставляет уведомление тренеру',len(after)==1 and 'Функциональная' in after[0]['message'])
save('pending-worker',f'PATCH /api/classes/2 → HTTP {changed[0]}\nX-Job-Id: {job}\nredis-cli LINDEX {prefix} 0\n'+raw.decode()+'\n\nGET /api/notifications до запуска → '+json.dumps(before,ensure_ascii=False)+'\n\n'+worker_log+'\nGET /api/notifications после запуска → '+json.dumps(after,ensure_ascii=False))
redis('-x','LPUSH',prefix,data=raw)
php('bin/worker.php','--until-empty')
check('Повтор того же задания не дублирует уведомление',len(body(request('GET','/api/notifications',trainer)))==1)
report=request('POST','/api/reports',admin)
location=report[1]['Location']
check('Заказ отчёта: 202, Location и queued', report[0]==202 and body(report)['status']=='queued' and state()['reports']['waiting']==1)
check('Скачивание до готовности возвращает 409',request('GET',location+'/download',admin)[0]==409)
check('Тренер не видит административный отчёт',request('GET',location,trainer)[0]==403)
report_worker=php('bin/worker.php','--queue=reports','--until-empty')
ready=body(request('GET',location,admin))
csv=request('GET',location+'/download',admin)
check('Отдельный воркер создаёт CSV с BOM и шестью строками', ready['status']=='done' and ready['rows_count']==6 and csv[0]==200 and csv[2].startswith(b'\xef\xbb\xbf') and 'Занятие' in csv[2].decode('utf-8-sig'))
check('Отсутствующий отчёт возвращает 404',request('GET','/api/reports/99999',admin)[0]==404)
save('report-flow',f'POST /api/reports → HTTP {report[0]}\nLocation: {location}\nX-Job-Id: {report[1]["X-Job-Id"]}\n'+json.dumps(body(report),ensure_ascii=False)+'\n\n'+report_worker+'\n'+json.dumps(ready,ensure_ascii=False)+'\n\n'+csv[2].decode('utf-8-sig'))
log=php('bin/queue-demo.php','--fail')+php('bin/worker.php','--until-empty')+php('bin/queue-stats.php','--dead')
check('Два повтора и переход в мёртвую очередь',log.count('повтор позже')==2 and state()['default']['dead']==1)
save('retry-dead',log)
queued=php('bin/queue-demo.php','--slow')
worker=background('--once')
try:
    deadline=time.monotonic()+10
    while state()['default']['processing']!=1:
        assert time.monotonic()<deadline
        time.sleep(.08)
    processing=php('bin/queue-stats.php')
finally:
    worker.kill()
    killed=worker.communicate(timeout=5)[0].decode('utf-8')
stalled=php('bin/queue-stats.php')
check('Принудительная остановка оставляет задачу в processing',state()['default']['processing']==1)
recovered=php('bin/worker.php','--until-empty')
check('Перезапуск возвращает и выполняет задачу', 'возвращено в очередь' in recovered and state()['default']['processing']==0 and state()['default']['waiting']==0)
save('worker-recovery',queued+killed+'\nПеред остановкой:\n'+processing+'\nПосле принудительной остановки:\n'+stalled+'\nПерезапуск:\n'+recovered)

workers=[background(),background('--queue=reports')]
rows=[]
try:
    status='done'
    for mode in (True,False):
        for operation in ('Уведомление','CSV-отчёт'):
            for index in range(5):
                start=time.perf_counter()
                if operation=='Уведомление':
                    status='active' if status=='done' else 'done'
                    existing=len(body(request('GET','/api/notifications',trainer)))
                    start=time.perf_counter()
                    response=change(status,mode)
                    assert response[0]==200 and response[1].get('X-Job-Id')
                    probe=lambda:len(body(request('GET','/api/notifications',trainer)))>existing
                else:
                    response=request('POST','/api/reports',admin,sync=mode)
                    assert response[0]==202 and response[1].get('Location')
                    probe=lambda:body(request('GET',response[1]['Location'],admin))['status']=='done'
                while not probe():
                    assert time.perf_counter()-start<12
                    time.sleep(.08)
                rows.append(dict(operation=operation,mode='sync' if mode else 'async',sample=index+1,http_ms=response[3],ready_ms=(time.perf_counter()-start)*1000))
finally:
    for proc in workers:
        proc.kill()
        proc.communicate(timeout=8)
(out/'measurements.json').write_text(json.dumps(rows,ensure_ascii=False,indent=2),encoding='utf-8')
table=['| Операция | Режим | N | Среднее HTTP, мс | Среднее до результата, мс |','| --- | --- | ---: | ---: | ---: |']
for operation in ('Уведомление','CSV-отчёт'):
    for mode in ('sync','async'):
        subset=[row for row in rows if row['operation']==operation and row['mode']==mode]
        table.append(f"| {operation} | {mode} | {len(subset)} | {mean(x['http_ms'] for x in subset):.1f} | {mean(x['ready_ms'] for x in subset):.1f} |")
save('measurements','\n'.join(table)+'\n')
save('async-tests','\n'.join(results)+f'\n\nИтого: {len(results)} прошло, 0 не прошло\n')
print('\n'.join(table),flush=True)
