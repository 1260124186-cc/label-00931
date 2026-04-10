<?php
namespace Helpers;

class Database
{
    private static $instance = null;
    private $pdo;

    private function __construct(array $config)
    {
        $dsn = sprintf('mysql:host=%s;port=%d;dbname=%s;charset=%s',
            $config['host'], $config['port'], $config['database'], $config['charset']);
        $this->pdo = new \PDO($dsn, $config['username'], $config['password'], [
            \PDO::ATTR_ERRMODE => \PDO::ERRMODE_EXCEPTION,
            \PDO::ATTR_DEFAULT_FETCH_MODE => \PDO::FETCH_ASSOC,
            \PDO::ATTR_EMULATE_PREPARES => false,
            \PDO::MYSQL_ATTR_INIT_COMMAND => 'SET NAMES utf8mb4',
        ]);
    }

    public static function getInstance(array $config = []): self
    {
        if (self::$instance === null) {
            self::$instance = new self($config);
        }
        return self::$instance;
    }

    public function getConnection(): \PDO
    {
        return $this->pdo;
    }

    public function query(string $sql, array $params = []): \PDOStatement
    {
        $stmt = $this->pdo->prepare($sql);
        $stmt->execute($params);
        return $stmt;
    }

    public function fetch(string $sql, array $params = []): ?array
    {
        $stmt = $this->query($sql, $params);
        $result = $stmt->fetch();
        return $result ?: null;
    }

    public function fetchAll(string $sql, array $params = []): array
    {
        $stmt = $this->query($sql, $params);
        return $stmt->fetchAll();
    }

    public function insert(string $table, array $data): int
    {
        $fields = array_keys($data);
        $placeholders = array_map(function ($f) { return ':' . $f; }, $fields);
        $sql = sprintf('INSERT INTO `%s` (`%s`) VALUES (%s)',
            $table, implode('`, `', $fields), implode(', ', $placeholders));
        $this->query($sql, $data);
        return (int)$this->pdo->lastInsertId();
    }

    public function update(string $table, array $data, string $where, array $params = []): int
    {
        $sets = [];
        foreach ($data as $key => $value) {
            $sets[] = "`{$key}` = :set_{$key}";
            $params['set_' . $key] = $value;
        }
        $sql = sprintf('UPDATE `%s` SET %s WHERE %s', $table, implode(', ', $sets), $where);
        $stmt = $this->query($sql, $params);
        return $stmt->rowCount();
    }

    public function delete(string $table, string $where, array $params = []): int
    {
        $sql = sprintf('DELETE FROM `%s` WHERE %s', $table, $where);
        $stmt = $this->query($sql, $params);
        return $stmt->rowCount();
    }

    public function count(string $table, string $where = '1=1', array $params = []): int
    {
        $sql = sprintf('SELECT COUNT(*) as cnt FROM `%s` WHERE %s', $table, $where);
        $row = $this->fetch($sql, $params);
        return (int)($row['cnt'] ?? 0);
    }

    public function paginate(string $sql, array $params, int $page, int $perPage): array
    {
        $page = max(1, $page);
        $perPage = max(1, min(100, $perPage));

        // 计算总数
        $countSql = 'SELECT COUNT(*) as cnt FROM (' . $sql . ') as _t';
        $total = (int)$this->fetch($countSql, $params)['cnt'];

        $totalPages = (int)ceil($total / $perPage);
        $offset = ($page - 1) * $perPage;

        $listSql = $sql . " LIMIT {$perPage} OFFSET {$offset}";
        $list = $this->fetchAll($listSql, $params);

        return [
            'list' => $list,
            'total' => $total,
            'page' => $page,
            'per_page' => $perPage,
            'total_pages' => $totalPages,
        ];
    }

    public function beginTransaction(): void
    {
        $this->pdo->beginTransaction();
    }

    public function commit(): void
    {
        $this->pdo->commit();
    }

    public function rollback(): void
    {
        $this->pdo->rollBack();
    }
}
