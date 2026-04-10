<?php
namespace Controllers\Admin;

use Controllers\BaseController;
use Helpers\Request;
use Helpers\Response;
use Helpers\OperationLog;

class ShopController extends BaseController
{
    public function listItems(array $params = []): void
    {
        $page = (int)Request::input('page', 1);
        $result = $this->db->paginate(
            "SELECT * FROM shop_items ORDER BY sort_order ASC, id ASC",
            [], $page, 20
        );
        Response::success($result);
    }

    public function create(array $params = []): void
    {
        $data = Request::validate([
            'name' => 'required|min:2|max:100',
            'price' => 'required|numeric',
        ]);

        // 检查商品名称是否已存在
        $itemName = htmlspecialchars($data['name'], ENT_QUOTES, 'UTF-8');
        $exists = $this->db->fetch("SELECT id FROM shop_items WHERE name = :name", ['name' => $itemName]);
        if ($exists) {
            Response::error('商品名称已存在');
        }

        $now = date('Y-m-d H:i:s');
        $id = $this->db->insert('shop_items', [
            'name' => $itemName,
            'description' => Request::input('description', ''),
            'image' => Request::input('image', ''),
            'price' => round((float)$data['price'], 2),
            'stock' => (int)Request::input('stock', -1),
            'sort_order' => (int)Request::input('sort_order', 0),
            'status' => (int)Request::input('status', 1),
            'created_at' => $now,
            'updated_at' => $now,
        ]);

        OperationLog::log('create_shop_item', 'admin', "添加商品: {$data['name']}");
        Response::success(['id' => $id], '商品添加成功');
    }

    public function update(array $params = []): void
    {
        $id = (int)($params['id'] ?? 0);
        $exists = $this->db->fetch("SELECT id FROM shop_items WHERE id = :id", ['id' => $id]);
        if (!$exists) {
            Response::error('商品不存在');
        }

        $input = Request::all();
        $updateData = ['updated_at' => date('Y-m-d H:i:s')];

        if (isset($input['name'])) $updateData['name'] = htmlspecialchars($input['name'], ENT_QUOTES, 'UTF-8');
        if (isset($input['description'])) $updateData['description'] = $input['description'];
        if (isset($input['image'])) $updateData['image'] = $input['image'];
        if (isset($input['price'])) $updateData['price'] = round((float)$input['price'], 2);
        if (isset($input['stock'])) $updateData['stock'] = (int)$input['stock'];
        if (isset($input['sort_order'])) $updateData['sort_order'] = (int)$input['sort_order'];
        if (isset($input['status'])) $updateData['status'] = (int)$input['status'];

        $this->db->update('shop_items', $updateData, 'id = :id', ['id' => $id]);

        OperationLog::log('update_shop_item', 'admin', "更新商品 ID: {$id}");
        Response::success(null, '商品更新成功');
    }

    public function delete(array $params = []): void
    {
        $id = (int)($params['id'] ?? 0);
        $this->db->delete('shop_items', 'id = :id', ['id' => $id]);

        OperationLog::log('delete_shop_item', 'admin', "删除商品 ID: {$id}");
        Response::success(null, '商品已删除');
    }
}
