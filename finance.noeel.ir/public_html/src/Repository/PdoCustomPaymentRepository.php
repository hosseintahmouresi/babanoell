<?php
declare(strict_types=1);
namespace Babanoell\Finance\Repository;

/** Portable SQL (MariaDB in production, SQLite in tests): no driver-specific functions. */
final class PdoCustomPaymentRepository
{
    public function __construct(private readonly \PDO $pdo) {}

    public function insert(array $row): void
    {
        $statement = $this->pdo->prepare('INSERT INTO finance_custom_payments(id,amount_rial,amount_toman,currency,payer_name,mobile,email,description,gateway,status,client_ip_hash,user_agent,created_at,updated_at) VALUES(:id,:amount_rial,:amount_toman,:currency,:payer_name,:mobile,:email,:description,:gateway,:status,:client_ip_hash,:user_agent,:created_at,:updated_at)');
        $statement->execute([
            'id' => $row['id'], 'amount_rial' => $row['amount_rial'], 'amount_toman' => $row['amount_toman'],
            'currency' => 'IRR', 'payer_name' => $row['payer_name'], 'mobile' => $row['mobile'],
            'email' => $row['email'], 'description' => $row['description'], 'gateway' => $row['gateway'],
            'status' => $row['status'], 'client_ip_hash' => $row['client_ip_hash'], 'user_agent' => $row['user_agent'],
            'created_at' => $row['created_at'], 'updated_at' => $row['created_at'],
        ]);
    }

    public function find(string $id): ?array
    {
        $statement = $this->pdo->prepare('SELECT * FROM finance_custom_payments WHERE id=:id');
        $statement->execute(['id' => $id]);
        $row = $statement->fetch(\PDO::FETCH_ASSOC);
        return is_array($row) ? $row : null;
    }

    public function setGatewayState(string $id, string $status, ?string $authority, ?string $code, ?string $message, string $now): void
    {
        $statement = $this->pdo->prepare('UPDATE finance_custom_payments SET status=:status,authority=COALESCE(:authority,authority),result_code=:code,message=:message,updated_at=:now WHERE id=:id');
        $statement->execute(['status' => $status, 'authority' => $authority, 'code' => $code, 'message' => $message, 'now' => $now, 'id' => $id]);
    }

    public function markPaid(string $id, string $refId, ?string $code, string $now): void
    {
        $statement = $this->pdo->prepare('UPDATE finance_custom_payments SET status=:status,ref_id=:ref,result_code=:code,message=:message,paid_at=:now,updated_at=:now WHERE id=:id');
        $statement->execute(['status' => 'paid', 'ref' => $refId, 'code' => $code, 'message' => 'پرداخت با موفقیت انجام شد.', 'now' => $now, 'id' => $id]);
    }

    public function countSince(string $ipHash, string $since): int
    {
        $statement = $this->pdo->prepare('SELECT COUNT(*) FROM finance_custom_payments WHERE client_ip_hash=:ip AND created_at>=:since');
        $statement->execute(['ip' => $ipHash, 'since' => $since]);
        return (int) $statement->fetchColumn();
    }

    /** @return array{items:array<int,array<string,mixed>>,page:int,per_page:int,total:int} */
    public function paginate(int $page, int $perPage, string $status = '', string $query = ''): array
    {
        $where = [];
        $params = [];
        if ($status !== '') { $where[] = 'status=:status'; $params['status'] = $status; }
        if ($query !== '') {
            $where[] = '(id=:exact OR mobile LIKE :mobile OR payer_name LIKE :name OR ref_id LIKE :ref)';
            $params['exact'] = $query;
            $params['mobile'] = '%' . $query . '%';
            $params['name'] = '%' . $query . '%';
            $params['ref'] = '%' . $query . '%';
        }
        $sql = $where === [] ? '' : ' WHERE ' . implode(' AND ', $where);
        $count = $this->pdo->prepare('SELECT COUNT(*) FROM finance_custom_payments' . $sql);
        $count->execute($params);
        $total = (int) $count->fetchColumn();
        $offset = ($page - 1) * $perPage;
        $list = $this->pdo->prepare('SELECT * FROM finance_custom_payments' . $sql . ' ORDER BY created_at DESC, id DESC LIMIT :limit OFFSET :offset');
        foreach ($params as $key => $value) $list->bindValue($key, $value);
        $list->bindValue('limit', $perPage, \PDO::PARAM_INT);
        $list->bindValue('offset', $offset, \PDO::PARAM_INT);
        $list->execute();
        return ['items' => $list->fetchAll(\PDO::FETCH_ASSOC) ?: [], 'page' => $page, 'per_page' => $perPage, 'total' => $total];
    }
}
