<?php
declare(strict_types=1);

use Babanoell\Loans\Repository\PdoLoanRepository;

if (PHP_SAPI !== 'cli') exit(1);
if (!in_array('sqlite', PDO::getAvailableDrivers(), true)) {
    fwrite(STDERR, "Enable pdo_sqlite for the case filter fixture.\n");
    exit(1);
}
$root = dirname(__DIR__);
spl_autoload_register(static function (string $class) use ($root): void {
    $prefix = 'Babanoell\\Loans\\';
    if (!str_starts_with($class, $prefix)) return;
    $file = $root.'/src/'.str_replace('\\','/',substr($class,strlen($prefix))).'.php';
    if (is_file($file)) require_once $file;
});
$pdo = new PDO('sqlite::memory:', options: [PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION,PDO::ATTR_DEFAULT_FETCH_MODE=>PDO::FETCH_ASSOC]);
$pdo->exec(<<<'SQL'
CREATE TABLE installment_plans (id TEXT PRIMARY KEY, name TEXT);
CREATE TABLE installment_plan_versions (id TEXT PRIMARY KEY, type TEXT, version INTEGER);
CREATE TABLE loan_requests (id TEXT PRIMARY KEY, plan_id TEXT DEFAULT 'plan', plan_version_id TEXT DEFAULT 'v1', status TEXT DEFAULT 'under_review',
    created_by_user_id TEXT, applicant_user_id TEXT, acceptor_user_id TEXT, assigned_bank_user_id TEXT, assigned_operations_user_id TEXT, merchant_id TEXT,
    facility_amount DECIMAL(20,2), requested_amount DECIMAL(20,2), wallet_charge DECIMAL(20,2) DEFAULT 0,
    final_settlement_amount DECIMAL(20,2) DEFAULT 0, acceptor_payment_amount DECIMAL(20,2) DEFAULT 0, leasing_deposit_amount DECIMAL(20,2) DEFAULT 0,
    installment_count INT, updated_at TEXT DEFAULT '2026-11-27 00:00:00', granted_at TEXT, settlement_date TEXT,
    settlement_cycle_id TEXT, settlement_status TEXT DEFAULT 'not_started');
INSERT INTO installment_plans VALUES ('plan','Sample');
INSERT INTO installment_plan_versions VALUES ('v1','market',1);
SQL);
$insert = $pdo->prepare('INSERT INTO loan_requests(id,created_by_user_id,facility_amount,requested_amount,installment_count) VALUES(?,?,?,?,?)');
foreach ([['a','self','1000.50','8000',12],['b','self',null,'1000.75',12],['c','other','1000.75','8000',12],['d','self','1000.75','8000',6],['e','self','1000.49','8000',12],['f','self','1000.76','8000',12]] as $row) {
    $insert->execute($row);
}
$pdo->exec("UPDATE loan_requests SET wallet_charge=99.50,final_settlement_amount=400,acceptor_payment_amount=450,leasing_deposit_amount=388919263 WHERE id='a'");
$pdo->exec("UPDATE loan_requests SET wallet_charge=100.00,acceptor_payment_amount=425,leasing_deposit_amount=615954811 WHERE id='b'");
$repo = new PdoLoanRepository($pdo);
$query = ['installment_count'=>'۱۲','amount_facility_from'=>'۱٬۰۰۰٫۵۰','amount_facility_to'=>'۱٬۰۰۰٫۷۵'];
$first = $repo->listRequests(1,1,'under_review','', 'self', null,$query);
$second = $repo->listRequests(2,1,'under_review','', 'self', null,$query);
if ($first['total'] !== 2 || $second['total'] !== 2 || array_column($first['items'],'id') !== ['b'] || array_column($second['items'],'id') !== ['a']) {
    throw new RuntimeException('Base visibility, inclusive decimal bounds or pagination differs.');
}
$wallet = $repo->listRequests(principalUserId: 'self', filters: $query + ['amount_wallet_from'=>'۱۰۰','amount_wallet_to'=>'۱۰۰']);
$final = $repo->listRequests(principalUserId: 'self', filters: $query + ['amount_settlement_from'=>'۴۰۰','amount_settlement_to'=>'۴۰۰']);
$fallback = $repo->listRequests(principalUserId: 'self', filters: $query + ['amount_settlement_from'=>'۴۲۵','amount_settlement_to'=>'۴۲۵']);
if (array_column($wallet['items'],'id') !== ['b'] || array_column($final['items'],'id') !== ['a'] || array_column($fallback['items'],'id') !== ['b']) {
    throw new RuntimeException('Wallet bounds or final and fallback merchant amounts differ.');
}
$leasing = $repo->listRequests(principalUserId: 'self', filters: $query + ['amount_leasing_from'=>'۳۸۸٬۹۱۹٬۲۶۳','amount_leasing_to'=>'۳۸۸٬۹۱۹٬۲۶۳']);
if (array_column($leasing['items'],'id') !== ['a']) throw new RuntimeException('Leasing deposit amount filter differs.');
foreach ([['installment_count'=>'۰'], ['installment_count'=>'۱٫۵'], ['amount_facility_from'=>'1e3'], ['amount_facility_from'=>'۱٬۰۰'], ['amount_facility_from'=>'۲','amount_facility_to'=>'۱'], ['amount_wallet_to'=>'نامعتبر']] as $malformed) {
    try {
        $repo->listRequests(filters: $malformed);
    } catch (InvalidArgumentException) {
        continue;
    }
    throw new RuntimeException('Invalid numeric filter was accepted.');
}
$merchant = str_repeat('a',26);
$bank = str_repeat('b',26);
$assign = $pdo->prepare("UPDATE loan_requests SET merchant_id=?,assigned_bank_user_id=? WHERE id IN ('a','c')");
$assign->execute([$merchant,$bank]);
$named = $repo->listRequests(principalUserId: 'self', filters: $query + ['merchant_id'=>$merchant,'assigned_bank_user_id'=>$bank]);
if (array_column($named['items'],'id') !== ['a']) throw new RuntimeException('Merchant or expert filtering changed case visibility.');
$merchantMatches = $repo->listRequests(principalUserId: 'self', filters: $query, merchantIds: [$merchant]);
$noMerchantMatches = $repo->listRequests(principalUserId: 'self', filters: $query, merchantIds: []);
if (array_column($merchantMatches['items'], 'id') !== ['a'] || $noMerchantMatches['total'] !== 0 || $noMerchantMatches['items'] !== []) {
    throw new RuntimeException('Merchant text lookup widened the case scope.');
}
$operations = str_repeat('d',26);
$update = $pdo->prepare("UPDATE loan_requests SET assigned_operations_user_id=?,settlement_status='pending' WHERE id IN ('a','c')");
$update->execute([$operations]);
$settlement = $repo->listRequests(principalUserId: 'self', filters: $query + ['assigned_operations_user_id'=>$operations,'settlement_status'=>'pending']);
if (array_column($settlement['items'],'id') !== ['a']) throw new RuntimeException('Operations and settlement filters must retain visibility.');
foreach ([['assigned_operations_user_id'=>'invalid'], ['settlement_status'=>'unknown']] as $malformed) {
    try {
        $repo->listRequests(filters: $malformed);
    } catch (InvalidArgumentException) {
        continue;
    }
    throw new RuntimeException('Invalid operations or settlement filter was accepted.');
}
$pdo->exec("UPDATE loan_requests SET updated_at='2026-11-26 20:30:00',granted_at='2026-11-27 11:00:00',settlement_date='2026-11-27 23:59:59',status='granted' WHERE id='a'");
$pdo->exec("UPDATE loan_requests SET updated_at='2026-11-27 20:30:00',granted_at='2026-11-27 11:00:00',settlement_date='2026-11-28 00:00:00' WHERE id='b'");
$day = '۱۴۰۵/۰۹/۰۶';
foreach (['edit','grant','settlement'] as $field) {
    $items = $repo->listRequests(principalUserId: 'self', filters: $query + ['date_'.$field.'_from'=>$day,'date_'.$field.'_to'=>$day]);
    if (array_column($items['items'],'id') !== ['a']) throw new RuntimeException('Incorrect date boundary or grant filter for '.$field);
}
$queueRows = $pdo->prepare("UPDATE loan_requests SET merchant_id=?,status='granted',settlement_status='awaiting_date' WHERE id IN ('d','e','f')");
$queueRows->execute([$merchant]);
$pdo->exec("UPDATE loan_requests SET settlement_cycle_id='cycle' WHERE id IN ('a','f')");
$pdo->exec("UPDATE loan_requests SET settlement_status='pending',settlement_date='2026-11-27' WHERE id='e'");
$scheduleQueue = $repo->listRequests(1, 1, principalUserId: 'self', filters: ['settlement_queue'=>'schedule']);
$readyQueue = $repo->listRequests(1, 1, principalUserId: 'self', filters: ['settlement_queue'=>'ready']);
if ($scheduleQueue['total'] !== 1 || array_column($scheduleQueue['items'], 'id') !== ['d']
    || $readyQueue['total'] !== 1 || array_column($readyQueue['items'], 'id') !== ['e']) {
    throw new RuntimeException('The financial queues must be narrowed before pagination.');
}
echo "[PASS] Persian numeric and date filters, inclusive bounds, visibility and pagination.\n";
