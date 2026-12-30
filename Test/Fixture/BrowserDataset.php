<?php
declare(strict_types=1);

namespace Loki\AdminSales\Test\Fixture;

use Magento\Authorization\Model\Role;
use Magento\Authorization\Model\Rules;
use Magento\Framework\App\ResourceConnection;
use Magento\Framework\FlagManager;
use Magento\Framework\ObjectManagerInterface;
use Magento\Sales\Model\Order;
use Magento\Sales\Model\Order\Creditmemo;
use Magento\Sales\Model\Order\Invoice;
use Magento\Sales\Model\Order\Shipment;
use Magento\User\Model\User;
use RuntimeException;

class BrowserDataset
{
    private const FLAG_PREFIX = 'loki_admin_sales_fixture_';

    public function __construct(
        private readonly DatabaseGuard $guard,
        private readonly SalesDataset $sales,
        private readonly ResourceConnection $resource,
        private readonly ObjectManagerInterface $objectManager,
        private readonly FlagManager $flags
    ) {
    }

    public function seed(string $run, string $password, string $namespace = 'all'): array
    {
        $this->guard->assertSafe();
        FixtureSafety::identity($run, 0);
        if (strlen($password) < 12) {
            throw new RuntimeException('LOKI_ADMIN_SALES_ADMIN_PASSWORD must contain at least 12 characters.');
        }
        $connection = $this->resource->getConnection();
        $connection->beginTransaction();
        try {
            if ($this->flags->getFlagData(self::FLAG_PREFIX . $run) !== null) {
                throw new RuntimeException('Browser fixture run already exists.');
            }
            $username = 'las_' . $run;
            $roleName = 'LAS fixture ' . $run;
            $user = $this->objectManager->create(User::class)->loadByUsername($username);
            $role = $this->objectManager->create(Role::class);
            $role->load($roleName, 'role_name');
            if ($user->getId() || $role->getId()) {
                throw new RuntimeException('Refusing to replace an existing administrator or role.');
            }
            $manifest = $this->sales->seed($run, $namespace);
            $role->setData([
                'parent_id' => 0,
                'tree_level' => 1,
                'sort_order' => 0,
                'role_type' => 'G',
                'user_type' => 2,
                'role_name' => $roleName,
            ]);
            $role->save();
            $this->objectManager->create(Rules::class)
                ->setRoleId($role->getId())
                ->setResources(['Magento_Backend::all'])
                ->saveRel();
            $user->setData([
                'username' => $username,
                'firstname' => 'Sales',
                'lastname' => 'Fixture ' . $run,
                'email' => 'loki-sales-admin-' . $run . '@example.invalid',
                'is_active' => 1,
                'interface_locale' => 'en_US',
                'role_id' => $role->getId(),
            ]);
            $user->setPassword($password);
            $user->save();
            $manifest['admin'] = [
                'id' => (int)$user->getId(),
                'username' => $username,
                'email' => (string)$user->getEmail(),
                'role_id' => (int)$role->getId(),
                'role_name' => $roleName,
            ];
            $this->flags->saveFlag(self::FLAG_PREFIX . $run, $manifest);
            $connection->commit();
            return $manifest;
        } catch (\Throwable $exception) {
            try {
                $connection->rollBack();
            } catch (\Throwable) {
                throw $exception;
            }
            throw $exception;
        }
    }

    public function cleanup(string $run): array
    {
        $this->guard->assertSafe();
        FixtureSafety::identity($run, 0);
        $connection = $this->resource->getConnection();
        $connection->beginTransaction();
        try {
            $manifest = $this->flags->getFlagData(self::FLAG_PREFIX . $run);
            if ($manifest === null) {
                $connection->commit();
                return ['run' => $run, 'deleted_order_ids' => [], 'deleted_admin_id' => null];
            }
            if (!is_array($manifest) || ($manifest['run'] ?? '') !== $run
                || !isset($manifest['admin'], $manifest['orders'])
            ) {
                throw new RuntimeException('Invalid fixture ownership manifest.');
            }
            $this->assertOrderOwnership($run, $manifest['orders']);
            [$user, $role] = $this->ownedAdministrator($run, $manifest['admin']);
            $result = $this->sales->cleanup($run, array_map('intval', array_column($manifest['orders'], 'id')));
            $this->sales->inSecureArea(static function () use ($user, $role): void {
                if ($user->getId()) {
                    $user->delete();
                }
                if ($role->getId()) {
                    $role->delete();
                }
            });
            $this->flags->deleteFlag(self::FLAG_PREFIX . $run);
            $connection->commit();
            return $result + ['deleted_admin_id' => (int)$manifest['admin']['id']];
        } catch (\Throwable $exception) {
            try {
                $connection->rollBack();
            } catch (\Throwable) {
                throw $exception;
            }
            throw $exception;
        }
    }

    public function restrict(string $run, string $resources): array
    {
        $this->guard->assertSafe();
        FixtureSafety::identity($run, 0);
        $manifest = $this->flags->getFlagData(self::FLAG_PREFIX . $run);
        if (!is_array($manifest) || !isset($manifest['admin'])) {
            throw new RuntimeException('An owned fixture manifest is required to restrict its role.');
        }
        [$user, $role] = $this->ownedAdministrator($run, $manifest['admin']);
        if (!$role->getId()) {
            throw new RuntimeException('The owned role no longer exists.');
        }
        $allowed = array_values(array_filter(explode(',', $resources)));
        $this->objectManager->create(Rules::class)
            ->setRoleId($role->getId())
            ->setResources($allowed)
            ->saveRel();
        $this->resource->getConnection()->update(
            $this->resource->getTableName('admin_user'),
            ['reload_acl_flag' => 1],
            ['user_id = ?' => (int)$user->getId()]
        );
        return ['run' => $run, 'role_id' => (int)$role->getId(), 'resources' => $allowed];
    }

    public function inspect(string $run): array
    {
        $this->guard->assertSafe();
        FixtureSafety::identity($run, 0);
        $manifest = $this->flags->getFlagData(self::FLAG_PREFIX . $run);
        if (!is_array($manifest) || ($manifest['run'] ?? '') !== $run
            || !isset($manifest['admin'], $manifest['orders'])
        ) {
            throw new RuntimeException('An owned fixture manifest is required for inspection.');
        }
        $this->assertOrderOwnership($run, $manifest['orders']);
        [$user, $role] = $this->ownedAdministrator($run, $manifest['admin']);
        if (!$user->getId() || !$role->getId()) {
            throw new RuntimeException('The owned administrator or role no longer exists.');
        }
        $roleIds = array_map('intval', $user->getRoles());
        if ($roleIds !== [(int)$role->getId()]) {
            throw new RuntimeException('Administrator role assignment no longer matches the ownership manifest.');
        }
        $snapshot = $manifest;
        $orderIds = array_map('intval', array_column($manifest['orders'], 'id'));
        foreach ([
            'orders' => Order::class,
            'invoices' => Invoice::class,
            'shipments' => Shipment::class,
            'creditmemos' => Creditmemo::class,
        ] as $key => $class) {
            if (!isset($manifest[$key]) || !is_array($manifest[$key]) || count($manifest[$key]) > 8) {
                throw new RuntimeException('Invalid document ownership manifest.');
            }
            $snapshot[$key] = [];
            foreach ($manifest[$key] as $record) {
                $entity = $this->objectManager->create($class)->load((int)$record['id']);
                $orderId = $entity instanceof Order ? (int)$entity->getId() : (int)$entity->getOrderId();
                if (!$entity->getId() || $entity->getIncrementId() !== $record['increment_id']
                    || $orderId !== (int)$record['order_id'] || !in_array($orderId, $orderIds, true)
                ) {
                    throw new RuntimeException('Document identity no longer matches the ownership manifest.');
                }
                $record['status'] = (string)($entity->getStatus() ?: $entity->getState());
                $record['state'] = (string)$entity->getState();
                $record['created_at'] = (string)$entity->getCreatedAt();
                $record['grand_total'] = (float)$entity->getGrandTotal();
                $record['store_id'] = (int)$entity->getStoreId();
                $snapshot[$key][] = $record;
            }
        }
        $snapshot['admin']['role_ids'] = $roleIds;
        $snapshot['bookmarks'] = $this->ownedBookmarks((int)$user->getId());
        $snapshot['ownership_verified'] = true;
        return $snapshot;
    }

    private function ownedBookmarks(int $userId): array
    {
        $connection = $this->resource->getConnection();
        $rows = $connection->fetchAll(
            $connection->select()
                ->from(
                    $this->resource->getTableName('ui_bookmark'),
                    ['id' => 'bookmark_id', 'user_id', 'namespace', 'identifier', 'current']
                )
                ->where('user_id = ?', $userId)
                ->order('bookmark_id ASC')
                ->limit(1001)
        );
        if (count($rows) > 1000) {
            throw new RuntimeException('Fixture administrator has more than 1000 bookmarks.');
        }
        foreach ($rows as &$row) {
            $row['id'] = (int)$row['id'];
            $row['user_id'] = (int)$row['user_id'];
            $row['current'] = (bool)$row['current'];
            if ($row['user_id'] !== $userId) {
                throw new RuntimeException('Bookmark does not belong to the fixture administrator.');
            }
        }
        return $rows;
    }

    private function assertOrderOwnership(string $run, array $records): void
    {
        if ($records === [] || count($records) > 8) {
            throw new RuntimeException('Incomplete fixture order ownership manifest.');
        }
        foreach ($records as $record) {
            $identity = FixtureSafety::identity($run, (int)$record['fixture_index']);
            $order = $this->objectManager->create(Order::class)->loadByIncrementId($identity['increment_id']);
            if ($order->getId() && ((int)$order->getId() !== (int)$record['id']
                || $order->getCustomerEmail() !== $identity['email'])
            ) {
                throw new RuntimeException('Order identity no longer matches the ownership manifest.');
            }
        }
    }

    private function ownedAdministrator(string $run, array $admin): array
    {
        $user = $this->objectManager->create(User::class)->load((int)$admin['id']);
        $role = $this->objectManager->create(Role::class)->load((int)$admin['role_id']);
        if ($user->getId() && ($user->getUsername() !== 'las_' . $run
            || $user->getEmail() !== 'loki-sales-admin-' . $run . '@example.invalid')
        ) {
            throw new RuntimeException('Administrator identity no longer matches the ownership manifest.');
        }
        if ($role->getId() && ($role->getRoleName() !== 'LAS fixture ' . $run || $role->getRoleType() !== 'G')) {
            throw new RuntimeException('Role identity no longer matches the ownership manifest.');
        }
        $connection = $this->resource->getConnection();
        $otherUsers = $connection->fetchOne(
            $connection->select()->from($this->resource->getTableName('authorization_role'), ['COUNT(*)'])
                ->where('parent_id = ?', (int)$admin['role_id'])
                ->where('user_id != ?', (int)$admin['id'])
        );
        if ((int)$otherUsers !== 0) {
            throw new RuntimeException('Fixture role is assigned to an unrelated administrator.');
        }
        return [$user, $role];
    }
}
