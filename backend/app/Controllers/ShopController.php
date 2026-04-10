<?php
namespace Controllers;

use Helpers\Request;
use Helpers\Response;
use Helpers\OperationLog;

class ShopController extends BaseController
{
    public function items(array $params = []): void
    {
        $items = $this->db->fetchAll(
            "SELECT id, name, description, image, price, stock, sort_order
             FROM shop_items
             WHERE status = 1
               AND id = (SELECT MIN(s2.id) FROM shop_items s2 WHERE s2.name = shop_items.name AND s2.status = 1)
             ORDER BY sort_order ASC, id ASC"
        );
        Response::success($items);
    }

    public function buy(array $params = []): void
    {
        $data = Request::validate([
            'item_id' => 'required|integer',
        ]);

        $itemId = (int)$data['item_id'];
        $quantity = max(1, (int)Request::input('quantity', 1));
        $userId = $this->authUserId();

        $item = $this->db->fetch("SELECT * FROM shop_items WHERE id = :id AND status = 1", ['id' => $itemId]);
        if (!$item) {
            Response::error('商品不存在或已下架');
        }

        $totalPrice = round((float)$item['price'] * $quantity, 2);

        // 检查库存
        if ((int)$item['stock'] !== -1 && (int)$item['stock'] < $quantity) {
            Response::error('库存不足');
        }

        $this->db->beginTransaction();
        try {
            $now = date('Y-m-d H:i:s');

            // 检查余额
            $user = $this->db->fetch("SELECT balance FROM users WHERE id = :id FOR UPDATE", ['id' => $userId]);
            if ((float)$user['balance'] < $totalPrice) {
                $this->db->rollback();
                Response::error('余额不足');
            }

            // 扣除余额
            $newBalance = round((float)$user['balance'] - $totalPrice, 2);
            $this->db->update('users', ['balance' => $newBalance, 'updated_at' => $now], 'id = :id', ['id' => $userId]);

            // 扣除库存
            if ((int)$item['stock'] !== -1) {
                $this->db->update('shop_items', [
                    'stock' => (int)$item['stock'] - $quantity,
                    'updated_at' => $now,
                ], 'id = :id', ['id' => $itemId]);
            }

            // 创建订单（订单号带微秒与随机数，避免并发重复）
            $orderNo = date('YmdHis') . substr((string)microtime(true), -6, 6) . str_pad((string)mt_rand(1, 9999), 4, '0', STR_PAD_LEFT);
            $orderNo = substr($orderNo, 0, 32);
            $orderId = $this->db->insert('orders', [
                'order_no' => $orderNo,
                'user_id' => $userId,
                'item_id' => $itemId,
                'quantity' => $quantity,
                'total_price' => $totalPrice,
                'status' => 1,
                'created_at' => $now,
            ]);

            // 记录流水
            $this->db->insert('transactions', [
                'user_id' => $userId,
                'type' => 6,
                'amount' => -$totalPrice,
                'balance_after' => $newBalance,
                'description' => "购买 {$item['name']} x{$quantity}",
                'ref_type' => 'order',
                'ref_id' => $orderId,
                'created_at' => $now,
            ]);

            $this->db->commit();

            OperationLog::log('buy', 'shop', "购买商品: {$item['name']} x{$quantity}, 金额: {$totalPrice}");

            $responseData = [
                'order_no' => $orderNo,
                'total_price' => number_format($totalPrice, 2, '.', ''),
                'balance' => number_format($newBalance, 2, '.', ''),
            ];

            $itemName = $item['name'];

            // 幸运礼包：随机奖励1-50元并充入余额（独立 try 避免 Redis/写入异常导致整笔购买报 500）
            if (strpos($itemName, '幸运') !== false || strpos($itemName, '礼包') !== false) {
                try {
                    $luckyAmount = round(mt_rand(100, 5000) / 100, 2); // 1.00 - 50.00
                    $luckyBalance = round($newBalance + $luckyAmount, 2);
                    $this->db->update('users', ['balance' => $luckyBalance, 'updated_at' => $now], 'id = :id', ['id' => $userId]);
                    $this->db->insert('transactions', [
                        'user_id' => $userId,
                        'type' => 1,
                        'amount' => $luckyAmount,
                        'balance_after' => $luckyBalance,
                        'description' => "幸运礼包奖励 ¥{$luckyAmount}",
                        'ref_type' => 'order',
                        'ref_id' => $orderId,
                        'created_at' => $now,
                    ]);
                    $responseData['lucky_amount'] = number_format($luckyAmount, 2, '.', '');
                    $responseData['balance'] = number_format($luckyBalance, 2, '.', '');
                } catch (\Exception $e) {
                    $this->logger->error('幸运礼包奖励写入失败: ' . $e->getMessage(), ['user_id' => $userId, 'order_id' => $orderId]);
                }
            }

            // VIP会员：标记用户VIP状态（独立 try 避免 Redis 不可用导致整笔购买报 500）
            if (strpos($itemName, 'VIP') !== false || strpos($itemName, '会员') !== false) {
                try {
                    $vipExpire = date('Y-m-d H:i:s', strtotime('+30 days'));
                    $this->redis->set("user:vip:{$userId}", $vipExpire, 30 * 86400);
                    $responseData['is_vip'] = true;
                    $responseData['vip_expire'] = $vipExpire;
                } catch (\Exception $e) {
                    $this->logger->error('VIP 状态写入失败: ' . $e->getMessage(), ['user_id' => $userId]);
                }
            }

            Response::success($responseData, '购买成功');

        } catch (\Exception $e) {
            if ($this->db->getConnection()->inTransaction()) {
                $this->db->rollback();
            }
            $this->logger->error('购买失败: ' . $e->getMessage(), ['trace' => $e->getTraceAsString()]);
            Response::error('购买失败，请重试', 500);
        }
    }

    public function orders(array $params = []): void
    {
        $page = (int)Request::input('page', 1);
        $result = $this->db->paginate(
            "SELECT o.*, i.name as item_name, i.image as item_image
             FROM orders o LEFT JOIN shop_items i ON o.item_id = i.id
             WHERE o.user_id = :uid ORDER BY o.created_at DESC",
            ['uid' => $this->authUserId()],
            $page, 20
        );
        Response::success($result);
    }
}
