<?php
return [
    // Auth
    ['GET', '/api/auth/public-key', 'AuthController@publicKey'],
    ['POST', '/api/auth/register', 'AuthController@register'],
    ['POST', '/api/auth/login', 'AuthController@login'],
    ['POST', '/api/auth/logout', 'AuthController@logout', 'auth'],
    ['GET', '/api/auth/profile', 'AuthController@profile', 'auth'],
    ['PUT', '/api/auth/profile', 'AuthController@updateProfile', 'auth'],

    // Chat
    ['GET', '/api/chat/rooms', 'ChatController@rooms', 'auth'],
    ['POST', '/api/chat/rooms', 'ChatController@createRoom', 'auth'],
    ['GET', '/api/chat/rooms/{id}/messages', 'ChatController@messages', 'auth'],
    ['POST', '/api/chat/rooms/{id}/messages', 'ChatController@sendMessage', 'auth'],
    ['GET', '/api/chat/rooms/{id}/members', 'ChatController@members', 'auth'],
    ['POST', '/api/chat/rooms/{id}/join', 'ChatController@join', 'auth'],
    ['POST', '/api/chat/rooms/{id}/leave', 'ChatController@leave', 'auth'],
    ['GET', '/api/chat/rooms/{id}/online', 'ChatController@online', 'auth'],

    // Red Packet
    ['POST', '/api/redpacket/send', 'RedPacketController@send', 'auth'],
    ['POST', '/api/redpacket/grab/{id}', 'RedPacketController@grab', 'auth'],
    ['GET', '/api/redpacket/{id}/detail', 'RedPacketController@detail', 'auth'],
    ['GET', '/api/redpacket/my/sent', 'RedPacketController@mySent', 'auth'],
    ['GET', '/api/redpacket/my/received', 'RedPacketController@myReceived', 'auth'],

    // Transfer
    ['POST', '/api/transfer/send', 'TransferController@send', 'auth'],
    ['GET', '/api/transfer/records', 'TransferController@records', 'auth'],

    // Shop
    ['GET', '/api/shop/items', 'ShopController@items', 'auth'],
    ['POST', '/api/shop/buy', 'ShopController@buy', 'auth'],
    ['GET', '/api/shop/orders', 'ShopController@orders', 'auth'],

    // Announcement
    ['GET', '/api/announcement/list', 'AnnouncementController@listAll'],
    ['GET', '/api/announcement/{id}', 'AnnouncementController@detail'],

    // Wallet
    ['GET', '/api/wallet/balance', 'WalletController@balance', 'auth'],
    ['GET', '/api/wallet/transactions', 'WalletController@transactions', 'auth'],

    // Recharge
    ['POST', '/api/recharge/qrcode', 'RechargeController@getQrCode', 'auth'],
    ['POST', '/api/recharge/mock-pay', 'RechargeController@mockPayCallback', 'auth'],
    ['POST', '/api/recharge/redeem', 'RechargeController@redeemCard', 'auth'],
    ['GET', '/api/recharge/records', 'RechargeController@records', 'auth'],

    // Admin
    ['GET', '/api/admin/dashboard', 'Admin\\DashboardController@index', 'admin'],
    ['GET', '/api/admin/users', 'Admin\\UserController@listUsers', 'admin'],
    ['PUT', '/api/admin/users/{id}/status', 'Admin\\UserController@updateStatus', 'admin'],
    ['PUT', '/api/admin/users/{id}/balance', 'Admin\\UserController@adjustBalance', 'admin'],
    ['GET', '/api/admin/settings', 'Admin\\SettingController@listSettings', 'admin'],
    ['PUT', '/api/admin/settings', 'Admin\\SettingController@update', 'admin'],
    ['GET', '/api/admin/announcements', 'Admin\\AnnouncementController@listAll', 'admin'],
    ['POST', '/api/admin/announcements', 'Admin\\AnnouncementController@create', 'admin'],
    ['PUT', '/api/admin/announcements/{id}', 'Admin\\AnnouncementController@update', 'admin'],
    ['DELETE', '/api/admin/announcements/{id}', 'Admin\\AnnouncementController@delete', 'admin'],
    ['GET', '/api/admin/rooms', 'Admin\\RoomController@listRooms', 'admin'],
    ['PUT', '/api/admin/rooms/{id}/status', 'Admin\\RoomController@updateStatus', 'admin'],
    ['GET', '/api/admin/shop/items', 'Admin\\ShopController@listItems', 'admin'],
    ['POST', '/api/admin/shop/items', 'Admin\\ShopController@create', 'admin'],
    ['PUT', '/api/admin/shop/items/{id}', 'Admin\\ShopController@update', 'admin'],
    ['DELETE', '/api/admin/shop/items/{id}', 'Admin\\ShopController@delete', 'admin'],
    ['GET', '/api/admin/orders', 'Admin\\OrderController@listOrders', 'admin'],
    ['GET', '/api/admin/logs', 'Admin\\LogController@listLogs', 'admin'],

    // Admin Recharge
    ['GET', '/api/admin/recharge/cards', 'Admin\\RechargeController@listCards', 'admin'],
    ['POST', '/api/admin/recharge/cards/generate', 'Admin\\RechargeController@generateCards', 'admin'],
    ['PUT', '/api/admin/recharge/cards/{id}/status', 'Admin\\RechargeController@updateStatus', 'admin'],
    ['DELETE', '/api/admin/recharge/cards/{id}', 'Admin\\RechargeController@deleteCard', 'admin'],
    ['GET', '/api/admin/recharge/statistics', 'Admin\\RechargeController@statistics', 'admin'],
];
