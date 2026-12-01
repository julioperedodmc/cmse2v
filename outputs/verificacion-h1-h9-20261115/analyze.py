"""Analyze captured read-only snapshots; never connects to production."""
import collections
import csv
import datetime as dt
import gzip
import hashlib
import json
from decimal import Decimal as D
from pathlib import Path

ROOT = Path(__file__).resolve().parent
DATA = json.loads(gzip.decompress((ROOT / 'evidence.json.gz').read_bytes()))
EXTRA = json.loads(gzip.decompress((ROOT / 'additional.json.gz').read_bytes()))
sessions, movements = DATA['sessions'], DATA['movements']
tags = {x['id']: x for x in DATA['tags']}
tariffs = {x['id']: x for x in DATA['tariffs']}
physical = {str(x['transaction_pk']): x for x in DATA['physical_transactions']}
vehicles = {x['user_id']: x for x in DATA['vehicle_counts']}
completed = [s for s in sessions if s['status'] == 'Completed']


def date(value):
    return dt.datetime.fromisoformat(value) if value else None


def snapshot(s):
    return json.loads(s['applied_tariff_snapshot'] or '{}')


def csv_file(name, rows, fields):
    with (ROOT / name).open('w', newline='') as f:
        w = csv.DictWriter(f, fieldnames=fields, extrasaction='ignore')
        w.writeheader()
        w.writerows(rows)


def same_physical_session(s):
    t = physical.get(s['transaction_id'])
    return bool(t) and abs((date(s['start_time']) - date(t['start_timestamp'])).total_seconds()) < 60


credit_stopped = [s for s in sessions if s['status'] == 'CreditStopped']
for s in credit_stopped:
    s['physical_start_matches_within_60s'] = same_physical_session(s)
csv_file('credit-stopped.csv', credit_stopped, [
    'id', 'transaction_id', 'start_time', 'stop_time', 'total_energy_kwh',
    'total_cost', 'debited_amount', 'currency', 'financial_locked_at',
    'physical_start_matches_within_60s',
])
mismatches = [dict(s, physical_start=physical[s['transaction_id']]['start_timestamp'])
              for s in sessions if s['transaction_id'] in physical and not same_physical_session(s)]
csv_file('physical-identity-mismatches.csv', mismatches,
         ['id', 'transaction_id', 'status', 'start_time', 'physical_start'])
by_reference = collections.defaultdict(list)
by_user = collections.defaultdict(list)
by_wallet = collections.defaultdict(list)
for m in movements:
    if m['is_session_charge'] or m['is_session_refund']:
        by_reference[(m['user_id'], str(m['reference_id'] or m['reference']))].append(m)
    if m['status'] == 'COMPLETED':
        by_user[m['user_id']].append(m)
        by_wallet[(m['wallet_id'], m['currency'])].append(m)

link_review = []
for s in completed:
    linked = by_reference[(s['user_id'], s['transaction_id'])]
    net = -sum((D(m['amount']) for m in linked if m['status'] == 'COMPLETED'), D(0))
    if abs(net - D(s['debited_amount'])) > D('.01'):
        link_review.append(dict(s, net_linked_amount=net,
                                classification='renamed_collision_reference' if 'OLD-COLLISION' in s['transaction_id']
                                else 'no_current_user_or_tag' if s['user_id'] is None and s['rfid_tag_id'] is None
                                else 'requires_review'))
csv_file('ledger-link-review.csv', link_review,
         ['id', 'transaction_id', 'currency', 'total_cost', 'debited_amount', 'net_linked_amount', 'classification'])

rate_diffs, current_diffs, crossed_edit = [], [], []
for s in completed:
    snap = snapshot(s)
    t = tariffs.get(s['tariff_id'], {})
    keys = [f'b{i}_price_kwh' for i in range(1, 5)]
    changed = [k for k in keys if snap.get(k) is not None and t.get(k) is not None
               and D(str(snap[k])) != D(str(t[k]))]
    if changed:
        current_diffs.append(dict(s, changed_price_fields=','.join(changed)))
    if t.get('updated_at') and s['stop_time'] and date(s['start_time']) < date(t['updated_at']) < date(s['stop_time']):
        crossed_edit.append(dict(s, tariff_updated_at=t['updated_at']))
    for b in snap.get('billing_breakdown', []):
        key = f"b{b['block']}_price_kwh"
        if snap.get(key) is not None and D(str(snap[key])) != D(str(b['rate'])):
            rate_diffs.append(dict(session_id=s['id'], transaction_id=s['transaction_id'],
                                   currency=s['currency'], block=b['block'], snapshot_rate=snap[key],
                                   recorded_rate=b['rate'], energy_kwh=b['energy_kwh'],
                                   nominal_delta=D(str(b['energy_kwh'])) * (D(str(b['rate'])) - D(str(snap[key])))))
csv_file('snapshot-rate-differences.csv', rate_diffs,
         ['session_id', 'transaction_id', 'currency', 'block', 'snapshot_rate', 'recorded_rate', 'energy_kwh', 'nominal_delta'])
csv_file('snapshot-vs-current-prices.csv', current_diffs,
         ['id', 'transaction_id', 'tariff_id', 'start_time', 'changed_price_fields'])
csv_file('sessions-spanning-tariff-update.csv', crossed_edit,
         ['id', 'transaction_id', 'tariff_id', 'start_time', 'stop_time', 'tariff_updated_at'])

virtual = [s for s in completed if tags.get(s['rfid_tag_id'], {}).get('is_virtual')]
virtual_by_tx = {s['transaction_id']: s for s in virtual}
interleaved = []
for s in virtual:
    for m in by_reference[(s['user_id'], s['transaction_id'])]:
        if not m['is_session_charge'] or m['status'] != 'COMPLETED':
            continue
        recharges = [r for r in by_user[s['user_id']] if r['type'] == 'RECHARGE' and D(r['amount']) > 0
                     and m['created_at'] < r['created_at'] < s['stop_time']]
        if recharges:
            interleaved.append(s['id'])
chronology = []
for wallet_movements in by_wallet.values():
    wallet_movements.sort(key=lambda m: (m['created_at'], m['id']))
    for prev, nxt in zip(wallet_movements, wallet_movements[1:]):
        s = virtual_by_tx.get(str(prev['reference_id'] or prev['reference']))
        if not s or not prev['is_session_charge'] or nxt['type'] != 'RECHARGE' or D(nxt['amount']) <= 0:
            continue
        if not (prev['created_at'] < nxt['created_at'] < s['stop_time']
                and nxt['updated_at'] <= s['stop_time'] and prev['updated_at'] >= nxt['updated_at']):
            continue
        expected = D(prev['balance_after']) + D(nxt['amount'])
        if abs(D(nxt['balance_after']) - expected) > D('.01'):
            chronology.append(dict(session_id=s['id'], transaction_id=s['transaction_id'],
                                   start_time=s['start_time'], wallet_id=prev['wallet_id'], currency=prev['currency'],
                                   charge_id=prev['id'], charge_amount=prev['amount'], charge_balance_after=prev['balance_after'],
                                   recharge_id=nxt['id'], recharge_amount=nxt['amount'], recharge_balance_after=nxt['balance_after'],
                                   expected_recharge_balance_after=expected,
                                   chronological_gap=D(nxt['balance_after']) - expected))
chronology.sort(key=lambda x: (x['start_time'], x['session_id']))
csv_file('chronological-ledger-discrepancies.csv', chronology, list(chronology[0]) if chronology else ['session_id'])

prior_vehicle = [s for s in virtual if s['user_id'] in vehicles
                 and vehicles[s['user_id']]['first_created_at'] <= s['start_time']]
cross_blocks = [s for s in completed if len({b.get('block') for b in snapshot(s).get('billing_breakdown', [])
                                           if D(str(b.get('energy_kwh', 0))) > 0}) > 1]
long_window = []
max_duration = 0
for s in sessions:
    if not s['start_time'] or not s['stop_time']:
        continue
    max_duration = max(max_duration, (date(s['stop_time']) - date(s['start_time'])).total_seconds())
    local_start = date(s['start_time']) - dt.timedelta(hours=4)
    local_stop = date(s['stop_time']) - dt.timedelta(hours=4)
    if local_stop > local_start.replace(hour=0, minute=0, second=0) + dt.timedelta(days=3):
        long_window.append(s)

user_roles = collections.defaultdict(list)
role_names = {r['id']: r['name'] for r in EXTRA['roles']}
for r in EXTRA['role_assignments']:
    user_roles[r['model_id']].append(role_names[r['role_id']])
all_by_tx = {s['transaction_id']: s for s in sessions}
stop_counts = collections.Counter()
stop_review = []
for log in EXTRA['stop_requests']:
    if log['operator_id'] is None:
        stop_counts['system'] += 1
        continue
    s = all_by_tx.get((log['tx_label'] or '').split(' ')[-1])
    if not s:
        stop_counts['unmatched'] += 1
    elif s['user_id'] == log['operator_id']:
        stop_counts['same_numeric_id'] += 1
    else:
        stop_counts['different_numeric_id'] += 1
        stop_review.append(dict(log, session_id=s['id'], session_user_id=s['user_id']))
csv_file('stop-identity-review.csv', stop_review,
         ['id', 'operator_id', 'session_id', 'session_user_id', 'created_at', 'tx_label', 'charge_box_id'])

summary = dict(
    capture=DATA['capture'], additional_capture=EXTRA['capture'], app_timezone=DATA['app_timezone'],
    sessions=len(sessions), completed=len(completed), movements=len(movements),
    first_session=min(s['start_time'] for s in sessions if s['start_time']),
    last_session=max(s['start_time'] for s in sessions if s['start_time']),
    completed_without_lock=sum(not s['financial_locked_at'] for s in completed),
    completed_cost_debit_mismatch=sum(abs(D(s['total_cost']) - D(s['debited_amount'])) > D('.01') for s in completed),
    credit_stopped=len(credit_stopped), credit_stopped_matching=sum(same_physical_session(s) for s in credit_stopped),
    credit_stopped_matching_positive=sum(same_physical_session(s) and D(s['total_energy_kwh']) > 0 for s in credit_stopped),
    credit_stopped_matching_kwh=sum((D(s['total_energy_kwh']) for s in credit_stopped if same_physical_session(s)), D(0)),
    physical_identity_mismatches=len(mismatches), ledger_link_review=len(link_review),
    ledger_link_classifications=dict(collections.Counter(x['classification'] for x in link_review)),
    time_fee_enabled_current=sum(bool(t['is_time_fee_enabled']) for t in DATA['tariffs']),
    full_snapshots=sum('b1_price_kwh' in snapshot(s) for s in completed),
    full_snapshots_time_fee_enabled=sum(bool(snapshot(s).get('is_time_fee_enabled')) for s in completed),
    nonzero_recorded_time_fee=sum(D(s['time_fee']) != 0 for s in sessions),
    current_price_snapshot_differences=len(current_diffs), recorded_rate_snapshot_differences=len(rate_diffs),
    sessions_spanning_tariff_update=len(crossed_edit),
    interleaved_recharge_sessions=len(set(interleaved)), chronological_discrepancies=len(chronology),
    chronological_wallets=len({r['wallet_id'] for r in chronology}), cross_block_sessions=len(cross_blocks),
    physical_transactions=len(physical), physical_closed=sum(bool(t['stop_timestamp']) for t in physical.values()),
    physical_ids_absent_in_cms=len(set(physical) - {s['transaction_id'] for s in sessions}),
    sessions_with_vehicle_id=sum(s['vehicle_id'] is not None for s in sessions),
    sessions_with_vehicle_text=sum(bool(s['has_vehicle_brand'] or s['has_vehicle_model'] or s['has_vehicle_plate']) for s in sessions),
    virtual_completed=len(virtual), virtual_with_prior_registered_vehicle=len(prior_vehicle),
    long_window_cases=len(long_window), max_duration_seconds=max_duration,
    stop_request_counts=dict(stop_counts), versions=DATA['versions'],
    carbon_time_fee_reproduction=EXTRA['carbon_time_fee_reproduction'],
    synthetic_96h_allocated_kwh=EXTRA['synthetic_96h_allocated_kwh'],
)
(ROOT / 'summary.json').write_text(json.dumps(summary, indent=2, ensure_ascii=False, default=str) + '\n')
hashes = []
repo = ROOT.parent.parent
for file, remote_hash in DATA['source_hashes'].items():
    local_hash = hashlib.sha256((repo / file).read_bytes()).hexdigest()
    copy = ROOT / 'deployed-source' / file
    if copy.exists():
        assert hashlib.sha256(copy.read_bytes()).hexdigest() == remote_hash, file
    hashes.append(dict(file=file, deployed_sha256=remote_hash, local_sha256=local_hash,
                       matches_local=remote_hash == local_hash))
(ROOT / 'source-comparison.json').write_text(json.dumps(hashes, indent=2) + '\n')
# Delete only the incomplete download produced by the first interrupted attempt.
incomplete = ROOT / 'evidence.json'
if incomplete.exists():
    incomplete.unlink()
print(json.dumps(summary, indent=2, default=str))
