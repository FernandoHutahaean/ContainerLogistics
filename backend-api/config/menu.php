<?php

return [
    'super_admin' => [
        ['label' => 'Dashboard', 'route' => 'admin.dashboard', 'icon' => 'grid', 'section' => 'Workspace'],
        ['label' => 'Persetujuan Akun', 'route' => 'admin.accounts.pending', 'icon' => 'shield', 'section' => 'Workspace'],
        ['label' => 'Manajemen Pengguna', 'route' => 'admin.users.index', 'icon' => 'users', 'section' => 'Workspace'],
        ['label' => 'Delivery Order', 'route' => 'admin.delivery-orders.index', 'icon' => 'orders', 'section' => 'Operasional'],
        ['label' => 'Live GPS & Bukti Foto', 'route' => 'admin.tracking.index', 'icon' => 'map', 'section' => 'Operasional'],
        ['label' => 'Chat Supir', 'route' => 'admin.chat.index', 'icon' => 'chat', 'section' => 'Operasional'],
        ['label' => 'Master Supir', 'route' => 'admin.drivers.index', 'icon' => 'driver', 'section' => 'Master Data'],
        ['label' => 'Master Unit', 'route' => 'admin.units.index', 'icon' => 'truck', 'section' => 'Master Data'],
        ['label' => 'Master Customer', 'route' => 'admin.customers.index', 'icon' => 'building', 'section' => 'Master Data'],
        ['label' => 'Invoice', 'route' => 'admin.invoices.index', 'icon' => 'receipt', 'section' => 'Keuangan'],
        ['label' => 'Ringkasan Bengkel', 'route' => 'admin.workshop', 'icon' => 'grid', 'section' => 'Bengkel'],
        ['label' => 'Transaksi Maintenance', 'route' => 'admin.maintenances.index', 'icon' => 'tools', 'section' => 'Bengkel'],
        ['label' => 'Status Armada', 'route' => 'admin.fleet-status.index', 'icon' => 'truck', 'section' => 'Bengkel'],
        ['label' => 'Riwayat Servis & Sparepart', 'route' => 'admin.maintenance-history.index', 'icon' => 'history', 'section' => 'Bengkel'],
    ],
    'admin' => [
        ['label' => 'Dashboard', 'route' => 'admin.dashboard', 'icon' => 'grid', 'section' => 'Workspace'],
        ['label' => 'Delivery Order', 'route' => 'admin.delivery-orders.index', 'icon' => 'orders', 'section' => 'Operasional'],
        ['label' => 'Live GPS & Bukti Foto', 'route' => 'admin.tracking.index', 'icon' => 'map', 'section' => 'Operasional'],
        ['label' => 'Chat Supir', 'route' => 'admin.chat.index', 'icon' => 'chat', 'section' => 'Operasional'],
        ['label' => 'Master Supir', 'route' => 'admin.drivers.index', 'icon' => 'driver', 'section' => 'Master Data'],
        ['label' => 'Master Unit', 'route' => 'admin.units.index', 'icon' => 'truck', 'section' => 'Master Data'],
        ['label' => 'Master Customer', 'route' => 'admin.customers.index', 'icon' => 'building', 'section' => 'Master Data'],
        ['label' => 'Invoice', 'route' => 'admin.invoices.index', 'icon' => 'receipt', 'section' => 'Keuangan'],
    ],
    'mekanik' => [
        ['label' => 'Ringkasan Bengkel', 'route' => 'admin.workshop', 'icon' => 'grid', 'section' => 'Bengkel'],
        ['label' => 'Transaksi Maintenance', 'route' => 'admin.maintenances.index', 'icon' => 'tools', 'section' => 'Bengkel'],
        ['label' => 'Status Armada', 'route' => 'admin.fleet-status.index', 'icon' => 'truck', 'section' => 'Bengkel'],
        ['label' => 'Riwayat Servis & Sparepart', 'route' => 'admin.maintenance-history.index', 'icon' => 'history', 'section' => 'Bengkel'],
    ],
    'supir' => [],
];
