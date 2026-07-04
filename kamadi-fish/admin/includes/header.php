<?php
require_once __DIR__ . '/../../config/database.php';
require_once __DIR__ . '/../../includes/functions.php';
startSession();
requireAdmin();
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?= isset($pageTitle) ? sanitize($pageTitle) . ' - ' : '' ?>Admin | PT Kamadi Fish Farm</title>
    <!-- Bootstrap 5.3 -->
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.2/dist/css/bootstrap.min.css" rel="stylesheet">
    <!-- Font Awesome 6 -->
    <link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.0/css/all.min.css" rel="stylesheet">
    <!-- Google Fonts -->
    <link href="https://fonts.googleapis.com/css2?family=Poppins:wght@300;400;500;600;700&display=swap" rel="stylesheet">
    <!-- Custom CSS -->
    <link href="<?= SITE_URL ?>/assets/css/style.css" rel="stylesheet">
    <style>
        body { background: #f0f2f5; font-family: 'Poppins', sans-serif; }

        /* ══════════════════════════════════════
           SIDEBAR
        ══════════════════════════════════════ */
        .admin-sidebar {
            width: 260px; min-height: 100vh;
            background: linear-gradient(180deg, #0a1f14 0%, #1b4332 45%, #2d6a4f 100%);
            position: fixed; top: 0; left: 0;
            z-index: 1000; transition: all 0.3s; overflow-y: auto;
            border-right: 1px solid rgba(255,255,255,0.05);
        }
        .admin-sidebar .sidebar-brand {
            padding: 1.4rem 1.25rem;
            border-bottom: 1px solid rgba(255,255,255,0.08);
        }
        .admin-sidebar .nav-link {
            color: rgba(255,255,255,0.68);
            padding: 0.58rem 1.1rem;
            border-radius: 10px; margin: 1px 10px;
            transition: all 0.2s; font-size: 0.855rem;
            display: flex; align-items: center;
        }
        .admin-sidebar .nav-link:hover { color: #fff; background: rgba(255,255,255,0.12); }
        .admin-sidebar .nav-link.active {
            color: #fff;
            background: linear-gradient(135deg, rgba(82,183,136,0.3), rgba(30,96,145,0.2));
            box-shadow: inset 0 0 0 1px rgba(82,183,136,0.25);
        }
        .admin-sidebar .nav-link i { width: 20px; }
        .admin-sidebar .nav-section {
            font-size: 0.65rem; text-transform: uppercase;
            letter-spacing: 1.2px; color: rgba(255,255,255,0.3);
            padding: 0.8rem 1.5rem 0.2rem;
        }

        /* ══════════════════════════════════════
           MAIN LAYOUT
        ══════════════════════════════════════ */
        .admin-main { margin-left: 260px; min-height: 100vh; transition: all 0.3s; }
        .admin-topbar {
            background: rgba(255,255,255,0.97);
            backdrop-filter: blur(12px);
            padding: 0.65rem 1.5rem;
            border-bottom: 1px solid #eaecf0;
            position: sticky; top: 0; z-index: 999;
            box-shadow: 0 1px 8px rgba(0,0,0,0.05);
            display: flex; align-items: center; justify-content: space-between;
        }
        .admin-content { padding: 1.5rem; }

        /* ── Topbar store button ── */
        .admin-topbar-store-btn {
            display: flex; align-items: center; gap: 0.4rem;
            background: #f4f5f7; border: 1.5px solid #eaecf0;
            border-radius: 10px; padding: 0.38rem 0.85rem;
            color: #555; font-size: 0.78rem; font-weight: 600;
            text-decoration: none; transition: all 0.2s;
        }
        .admin-topbar-store-btn:hover {
            background: #f0faf5; border-color: #d8f3dc;
            color: #2d6a4f; transform: translateY(-1px);
        }
        .admin-topbar-icon-btn {
            width: 36px; height: 36px; border-radius: 10px;
            background: #f4f5f7; border: 1.5px solid #eaecf0;
            display: flex; align-items: center; justify-content: center;
            color: #888; font-size: 0.88rem; cursor: pointer;
            transition: all 0.2s; position: relative;
        }
        .admin-topbar-icon-btn:hover { background: #f0faf5; border-color: #d8f3dc; color: #2d6a4f; }
        .admin-topbar-notif-dot {
            position: absolute; top: 6px; right: 6px;
            width: 7px; height: 7px; border-radius: 50%;
            background: #e74c3c; border: 1.5px solid #fff;
        }

        /* ── Admin user pill button ── */
        .admin-user-btn {
            display: flex; align-items: center; gap: 0.55rem;
            background: linear-gradient(135deg, #f0faf5, #e8f4fd);
            border: 1.5px solid #d8f3dc; border-radius: 50px;
            padding: 0.28rem 0.85rem 0.28rem 0.28rem;
            cursor: pointer; transition: all 0.22s ease;
            outline: none !important; box-shadow: none !important;
        }
        .admin-user-btn:hover,
        .admin-user-btn[aria-expanded="true"] {
            background: linear-gradient(135deg, #e8f5e9, #dbeafe);
            border-color: #52b788;
            box-shadow: 0 4px 14px rgba(45,106,79,0.15) !important;
        }
        .admin-user-btn::after { display: none !important; }
        .admin-user-avatar {
            width: 32px; height: 32px; border-radius: 50%;
            background: linear-gradient(135deg, #2d6a4f, #1e6091);
            display: flex; align-items: center; justify-content: center;
            font-size: 0.82rem; font-weight: 800; color: #fff; flex-shrink: 0;
            box-shadow: 0 2px 8px rgba(45,106,79,0.3);
            border: 2px solid rgba(255,255,255,0.8);
        }
        .admin-user-info { line-height: 1.2; }
        .admin-user-name { font-size: 0.82rem; font-weight: 700; color: #1a1a2e; white-space: nowrap; }
        .admin-user-role { font-size: 0.62rem; color: #2d6a4f; font-weight: 600; }
        .admin-user-chevron {
            font-size: 0.55rem; color: #2d6a4f;
            transition: transform 0.22s ease; margin-left: 2px;
        }
        .admin-user-btn[aria-expanded="true"] .admin-user-chevron { transform: rotate(180deg); }

        /* ── Admin dropdown ── */
        .admin-user-dropdown {
            padding: 0.55rem !important; border: none !important;
            border-radius: 18px !important;
            box-shadow: 0 20px 56px rgba(0,0,0,0.14), 0 4px 16px rgba(0,0,0,0.07) !important;
            min-width: 240px !important; margin-top: 8px !important;
            overflow: hidden !important;
            animation: adminDdIn .2s cubic-bezier(0.34,1.2,0.64,1);
        }
        @keyframes adminDdIn {
            from { opacity:0; transform:translateY(-6px) scale(0.97); }
            to   { opacity:1; transform:translateY(0) scale(1); }
        }
        .admin-dd-header {
            display: flex; align-items: center; gap: 0.75rem;
            padding: 0.85rem 0.9rem;
            background: linear-gradient(135deg, #f0faf5, #e8f4fd);
            border-radius: 12px; margin-bottom: 0.35rem;
        }
        .admin-dd-avatar {
            width: 44px; height: 44px; border-radius: 50%;
            background: linear-gradient(135deg, #2d6a4f, #1e6091);
            display: flex; align-items: center; justify-content: center;
            font-size: 1.1rem; font-weight: 800; color: #fff; flex-shrink: 0;
            box-shadow: 0 4px 12px rgba(45,106,79,0.3);
        }
        .admin-dd-info { flex: 1; min-width: 0; }
        .admin-dd-name { font-size: 0.9rem; font-weight: 700; color: #1a1a2e; white-space: nowrap; overflow: hidden; text-overflow: ellipsis; }
        .admin-dd-role { font-size: 0.68rem; color: #2d6a4f; font-weight: 600; display: flex; align-items: center; gap: 0.3rem; margin-top: 2px; }
        .admin-dd-dot {
            width: 6px; height: 6px; border-radius: 50%; background: #2ecc71;
            display: inline-block; box-shadow: 0 0 0 2px rgba(46,204,113,0.25);
            animation: adminDotPulse 2s ease-in-out infinite;
        }
        @keyframes adminDotPulse {
            0%,100% { box-shadow: 0 0 0 2px rgba(46,204,113,0.25); }
            50%      { box-shadow: 0 0 0 5px rgba(46,204,113,0); }
        }
        .admin-dd-divider { height: 1px; background: #f0f2f5; margin: 0.3rem 0.25rem; }
        .admin-dd-item {
            display: flex !important; align-items: center !important; gap: 0.7rem !important;
            padding: 0.6rem 0.8rem !important; border-radius: 10px !important;
            text-decoration: none !important; color: #1a1a2e !important;
            transition: all 0.15s ease !important; cursor: pointer; width: 100%;
        }
        .admin-dd-item:hover { background: #f4f6f8 !important; transform: translateX(2px) !important; }
        .admin-dd-item-danger:hover { background: #fef2f2 !important; }
        .admin-dd-icon {
            width: 36px; height: 36px; border-radius: 10px;
            display: flex; align-items: center; justify-content: center;
            font-size: 0.85rem; flex-shrink: 0;
        }
        .admin-dd-text { flex: 1; min-width: 0; }
        .admin-dd-item-title { font-size: 0.855rem; font-weight: 600; color: #1a1a2e; line-height: 1.25; white-space: nowrap; }
        .admin-dd-item-sub { font-size: 0.68rem; color: #9aa5b4; margin-top: 1px; white-space: nowrap; }
        /* ══════════════════════════════════════
           WELCOME BANNER
        ══════════════════════════════════════ */
        .dash-welcome {
            background: linear-gradient(135deg, #0a1f14 0%, #1b4332 35%, #2d6a4f 65%, #1e6091 100%);
            border-radius: 24px; padding: 1.75rem 2rem;
            position: relative; overflow: hidden;
            box-shadow: 0 12px 40px rgba(27,67,50,0.35);
            margin-bottom: 1.5rem;
        }
        .dash-welcome::before {
            content: '';
            position: absolute; top: -60px; right: 80px;
            width: 220px; height: 220px;
            background: radial-gradient(circle, rgba(82,183,136,0.18) 0%, transparent 70%);
            border-radius: 50%;
            animation: orbFloat 6s ease-in-out infinite;
        }
        .dash-welcome::after {
            content: '';
            position: absolute; bottom: -70px; left: 25%;
            width: 180px; height: 180px;
            background: radial-gradient(circle, rgba(30,96,145,0.2) 0%, transparent 70%);
            border-radius: 50%;
            animation: orbFloat 8s ease-in-out infinite reverse;
        }
        @keyframes orbFloat {
            0%,100% { transform: translateY(0) scale(1); }
            50%      { transform: translateY(-15px) scale(1.05); }
        }
        .dash-welcome-content {
            display: flex; align-items: center;
            justify-content: space-between; gap: 1rem;
            position: relative; z-index: 1;
        }
        .dash-welcome-title {
            color: #fff; font-size: 1.4rem; font-weight: 800;
            margin: 0 0 0.35rem; letter-spacing: -0.01em;
        }
        .dash-welcome-sub {
            color: rgba(255,255,255,0.65); font-size: 0.82rem; margin: 0;
            display: flex; align-items: center; gap: 0.5rem; flex-wrap: wrap;
        }
        .dash-welcome-actions { display: flex; gap: 0.5rem; flex-shrink: 0; }
        .dash-welcome-fish {
            position: absolute; right: 20px; top: 50%;
            transform: translateY(-50%);
            font-size: 8rem; color: rgba(255,255,255,0.05);
            pointer-events: none; z-index: 0;
            animation: fishSwim 4s ease-in-out infinite;
        }
        @keyframes fishSwim {
            0%,100% { transform: translateY(-50%) rotate(-5deg); }
            50%      { transform: translateY(calc(-50% - 8px)) rotate(5deg); }
        }
        .dash-welcome-stats {
            display: flex; gap: 1.5rem; margin-top: 1rem;
            position: relative; z-index: 1;
            padding-top: 1rem;
            border-top: 1px solid rgba(255,255,255,0.1);
        }
        .dash-welcome-stat { display: flex; flex-direction: column; }
        .dash-welcome-stat-val { font-size: 1.3rem; font-weight: 800; color: #fff; line-height: 1; }
        .dash-welcome-stat-lbl { font-size: 0.67rem; color: rgba(255,255,255,0.5); margin-top: 2px; text-transform: uppercase; letter-spacing: 0.05em; }
        .dash-welcome-divider { width: 1px; background: rgba(255,255,255,0.15); align-self: stretch; }

        /* ── Alert banners ── */
        .dash-alert {
            display: flex; align-items: center; gap: 0.75rem;
            padding: 0.85rem 1.1rem; border-radius: 14px;
            font-size: 0.875rem; font-weight: 500;
        }
        .dash-alert-warning { background: #fff8e1; border: 1.5px solid #ffe082; color: #7c5c00; }
        .dash-alert-danger  { background: #ffeaea; border: 1.5px solid #ffcdd2; color: #7c1c1c; }
        .dash-alert-icon {
            width: 36px; height: 36px; border-radius: 10px;
            display: flex; align-items: center; justify-content: center;
            font-size: 1rem; flex-shrink: 0;
        }
        .dash-alert-warning .dash-alert-icon { background: #ffe082; color: #e65100; }
        .dash-alert-danger  .dash-alert-icon { background: #ffcdd2; color: #c62828; }
        .flex-1 { flex: 1; }

        /* ── Stat Cards ── */
        .dash-stat-card {
            border-radius: 20px; padding: 1.5rem 1.4rem;
            position: relative; overflow: hidden;
            box-shadow: 0 6px 24px rgba(0,0,0,0.12);
            transition: transform 0.28s cubic-bezier(0.34,1.2,0.64,1), box-shadow 0.25s ease;
            cursor: default;
        }
        .dash-stat-card:hover {
            transform: translateY(-6px);
            box-shadow: 0 18px 40px rgba(0,0,0,0.18);
        }
        .dash-stat-green  { background: linear-gradient(145deg, #0d2b1d, #1b4332, #2d6a4f); }
        .dash-stat-blue   { background: linear-gradient(145deg, #0d1f35, #1a3a5c, #1e6091); }
        .dash-stat-purple { background: linear-gradient(145deg, #2d0f45, #4a1a6b, #7b2d8b); }
        .dash-stat-orange { background: linear-gradient(145deg, #4a1e00, #7c3200, #e67e22); }

        /* shimmer line on top */
        .dash-stat-card::before {
            content: '';
            position: absolute; top: 0; left: 0; right: 0;
            height: 2px;
            background: linear-gradient(90deg, transparent, rgba(255,255,255,0.4), transparent);
        }

        .dash-stat-icon {
            width: 48px; height: 48px; border-radius: 14px;
            background: rgba(255,255,255,0.15);
            display: flex; align-items: center; justify-content: center;
            font-size: 1.3rem; color: #fff; margin-bottom: 1.1rem;
            border: 1px solid rgba(255,255,255,0.18);
            box-shadow: 0 4px 12px rgba(0,0,0,0.15);
        }
        .dash-stat-body { position: relative; z-index: 1; }
        .dash-stat-value {
            font-size: 1.65rem; font-weight: 800; color: #fff;
            line-height: 1.1; margin-bottom: 0.2rem;
            white-space: nowrap; overflow: hidden; text-overflow: ellipsis;
            letter-spacing: -0.02em;
        }
        .dash-stat-label { font-size: 0.78rem; color: rgba(255,255,255,0.65); font-weight: 500; letter-spacing: 0.01em; }
        .dash-stat-sub {
            font-size: 0.72rem; margin-top: 0.5rem;
            display: flex; align-items: center; gap: 0.3rem;
            background: rgba(255,255,255,0.1);
            padding: 0.25rem 0.6rem; border-radius: 20px;
            width: fit-content;
        }
        .dash-stat-sub.text-success { color: #6ee7b7 !important; }
        .dash-stat-sub.text-danger  { color: #fca5a5 !important; }
        .dash-stat-sub.text-info    { color: #93c5fd !important; }
        .dash-stat-badge {
            position: absolute; top: 1rem; right: 1rem;
            background: rgba(255,255,255,0.2);
            color: #fff; font-size: 0.65rem; font-weight: 700;
            padding: 0.22rem 0.65rem; border-radius: 20px;
            border: 1px solid rgba(255,255,255,0.25);
            backdrop-filter: blur(4px);
        }
        .dash-stat-bg-icon {
            position: absolute; bottom: -14px; right: -10px;
            font-size: 6.5rem; color: rgba(255,255,255,0.05);
            pointer-events: none; line-height: 1;
        }
        /* sparkline canvas inside stat card */
        .dash-stat-sparkline {
            position: absolute; bottom: 0; left: 0; right: 0;
            height: 50px; opacity: 0.35;
        }

        /* ── Mini stat cards ── */
        .dash-mini-card {
            background: #fff; border-radius: 16px;
            padding: 1.1rem 1.2rem;
            display: flex; align-items: center; gap: 0.9rem;
            box-shadow: 0 2px 12px rgba(0,0,0,0.06);
            transition: all 0.25s cubic-bezier(0.34,1.2,0.64,1);
            border: 1.5px solid transparent;
        }
        .dash-mini-card:hover {
            transform: translateY(-3px);
            box-shadow: 0 8px 24px rgba(0,0,0,0.1);
            border-color: #e8f5e9;
        }
        .dash-mini-icon {
            width: 46px; height: 46px; border-radius: 14px;
            display: flex; align-items: center; justify-content: center;
            font-size: 1.15rem; flex-shrink: 0;
        }
        .dash-mini-value { font-size: 1.45rem; font-weight: 800; color: #1a1a2e; line-height: 1; }
        .dash-mini-label { font-size: 0.72rem; color: #6c757d; margin-top: 3px; font-weight: 500; }

        /* ── Dash Cards (panels) ── */
        .dash-card {
            background: #fff; border-radius: 20px;
            box-shadow: 0 2px 16px rgba(0,0,0,0.06);
            overflow: hidden;
            border: 1px solid rgba(0,0,0,0.04);
            transition: box-shadow 0.2s;
        }
        .dash-card:hover { box-shadow: 0 6px 28px rgba(0,0,0,0.09); }
        .dash-card-header {
            padding: 1.1rem 1.35rem;
            border-bottom: 1px solid #f4f5f7;
            display: flex; align-items: center; justify-content: space-between;
            background: linear-gradient(135deg, #fafbfc, #fff);
        }
        .dash-card-title {
            font-size: 0.92rem; font-weight: 700; color: #1a1a2e;
            display: flex; align-items: center; gap: 0.55rem;
        }
        .dash-card-title i {
            color: #2d6a4f; width: 28px; height: 28px;
            background: #f0faf5; border-radius: 8px;
            display: flex; align-items: center; justify-content: center;
            font-size: 0.8rem;
        }
        .dash-card-badge {
            font-size: 0.7rem; font-weight: 600;
            background: linear-gradient(135deg, #f0faf5, #e8f4fd);
            color: #2d6a4f;
            padding: 0.22rem 0.7rem; border-radius: 20px;
            border: 1px solid #d8f3dc;
        }
        .dash-card-link {
            font-size: 0.78rem; font-weight: 600; color: #2d6a4f;
            text-decoration: none; transition: all 0.2s;
            display: flex; align-items: center; gap: 0.3rem;
            padding: 0.25rem 0.65rem; border-radius: 8px;
            background: #f0faf5; border: 1px solid #d8f3dc;
        }
        .dash-card-link:hover { background: #2d6a4f; color: #fff; border-color: #2d6a4f; }
        .dash-card-body { padding: 1.15rem 1.35rem; }

        /* Donut legend */
        .dash-donut-legend { display: flex; flex-direction: column; gap: 0.45rem; }
        .dash-legend-item {
            display: flex; align-items: center; gap: 0.55rem;
            font-size: 0.8rem; padding: 0.3rem 0.5rem;
            border-radius: 8px; transition: background 0.15s;
        }
        .dash-legend-item:hover { background: #f8f9fb; }
        .dash-legend-dot { width: 10px; height: 10px; border-radius: 50%; flex-shrink: 0; }
        .dash-legend-label { flex: 1; color: #555; }
        .dash-legend-val { font-weight: 700; color: #1a1a2e; }

        /* ── Top Products ── */
        .dash-product-row {
            display: flex; align-items: center; gap: 0.9rem;
            padding: 0.75rem 0;
            border-bottom: 1px solid #f4f5f7;
            transition: background 0.15s;
        }
        .dash-product-row:last-child { border-bottom: none; }
        .dash-product-row:hover { background: #fafbfc; margin: 0 -1.35rem; padding-left: 1.35rem; padding-right: 1.35rem; border-radius: 10px; }
        .dash-product-rank {
            width: 28px; height: 28px; border-radius: 9px;
            display: flex; align-items: center; justify-content: center;
            font-size: 0.72rem; font-weight: 800; color: #fff;
            flex-shrink: 0; box-shadow: 0 2px 6px rgba(0,0,0,0.15);
        }
        .dash-product-info { flex: 1; min-width: 0; }
        .dash-product-name {
            font-size: 0.84rem; font-weight: 600; color: #1a1a2e;
            white-space: nowrap; overflow: hidden; text-overflow: ellipsis;
            margin-bottom: 0.35rem;
        }
        .dash-product-bar-wrap {
            height: 6px; background: #f0f0f0; border-radius: 4px; overflow: hidden;
        }
        .dash-product-bar {
            height: 100%;
            background: linear-gradient(90deg, #2d6a4f, #52b788, #1e6091);
            border-radius: 4px;
            transition: width 1s cubic-bezier(0.34,1.2,0.64,1);
        }
        .dash-product-stats { text-align: right; flex-shrink: 0; }
        .dash-product-sold { font-size: 0.72rem; color: #6c757d; }
        .dash-product-rev  { font-size: 0.8rem; font-weight: 700; color: #2d6a4f; }

        /* ── Recent Customers ── */
        .dash-customer-row {
            display: flex; align-items: center; gap: 0.8rem;
            padding: 0.65rem 0; border-bottom: 1px solid #f4f5f7;
            transition: background 0.15s;
        }
        .dash-customer-row:last-child { border-bottom: none; }
        .dash-customer-row:hover { background: #fafbfc; margin: 0 -1.35rem; padding-left: 1.35rem; padding-right: 1.35rem; border-radius: 10px; }
        .dash-customer-avatar {
            width: 38px; height: 38px; border-radius: 50%;
            display: flex; align-items: center; justify-content: center;
            font-size: 0.88rem; font-weight: 700; color: #fff; flex-shrink: 0;
            box-shadow: 0 2px 8px rgba(0,0,0,0.15);
        }
        .dash-customer-info { flex: 1; min-width: 0; }
        .dash-customer-name {
            font-size: 0.84rem; font-weight: 600; color: #1a1a2e;
            white-space: nowrap; overflow: hidden; text-overflow: ellipsis;
        }
        .dash-customer-email {
            font-size: 0.72rem; color: #6c757d;
            white-space: nowrap; overflow: hidden; text-overflow: ellipsis;
        }
        .dash-customer-time {
            font-size: 0.68rem; color: #aaa; flex-shrink: 0;
            background: #f4f5f7; padding: 0.2rem 0.5rem; border-radius: 6px;
        }

        /* ── Orders Table ── */
        .dash-table { font-size: 0.855rem; }
        .dash-table thead th {
            background: #f8f9fb; color: #6c757d;
            font-size: 0.7rem; font-weight: 700;
            text-transform: uppercase; letter-spacing: 0.06em;
            border-bottom: 1px solid #eaecf0; padding: 0.8rem 1.1rem;
        }
        .dash-table tbody td { padding: 0.9rem 1.1rem; vertical-align: middle; border-color: #f4f5f7; }
        .dash-table tbody tr { transition: background 0.15s; }
        .dash-table tbody tr:hover { background: #fafbfc; }
        .dash-order-num {
            font-size: 0.78rem; font-weight: 700; color: #1a1a2e;
            font-family: 'Courier New', monospace;
            background: #f4f5f7; padding: 0.2rem 0.5rem; border-radius: 6px;
        }
        .dash-table-avatar {
            width: 32px; height: 32px; border-radius: 50%;
            background: linear-gradient(135deg, #2d6a4f, #1e6091);
            display: flex; align-items: center; justify-content: center;
            font-size: 0.72rem; font-weight: 700; color: #fff; flex-shrink: 0;
            box-shadow: 0 2px 6px rgba(45,106,79,0.25);
        }
        .dash-btn-view {
            background: #f0faf5; color: #2d6a4f;
            border: 1px solid #d8f3dc; border-radius: 8px;
            font-size: 0.75rem; font-weight: 600; padding: 0.3rem 0.75rem;
            transition: all 0.2s; white-space: nowrap;
        }
        .dash-btn-view:hover { background: #2d6a4f; color: #fff; border-color: #2d6a4f; transform: translateY(-1px); }

        /* ── Quick Actions ── */
        .dash-quick-actions {
            display: grid; grid-template-columns: repeat(4, 1fr); gap: 0.75rem;
            margin-bottom: 1.5rem;
        }
        .dash-quick-btn {
            background: #fff; border-radius: 16px;
            padding: 1.1rem 0.75rem;
            display: flex; flex-direction: column; align-items: center; gap: 0.5rem;
            text-decoration: none; color: #1a1a2e;
            box-shadow: 0 2px 12px rgba(0,0,0,0.06);
            transition: all 0.25s cubic-bezier(0.34,1.2,0.64,1);
            border: 1.5px solid transparent;
            text-align: center;
        }
        .dash-quick-btn:hover {
            transform: translateY(-4px);
            box-shadow: 0 10px 28px rgba(0,0,0,0.1);
            color: #1a1a2e;
        }
        .dash-quick-btn:nth-child(1):hover { border-color: #d8f3dc; background: #f0faf5; }
        .dash-quick-btn:nth-child(2):hover { border-color: #bfdbfe; background: #eff6ff; }
        .dash-quick-btn:nth-child(3):hover { border-color: #fde68a; background: #fffbeb; }
        .dash-quick-btn:nth-child(4):hover { border-color: #fecaca; background: #fef2f2; }
        .dash-quick-icon {
            width: 44px; height: 44px; border-radius: 14px;
            display: flex; align-items: center; justify-content: center;
            font-size: 1.15rem;
        }
        .dash-quick-label { font-size: 0.75rem; font-weight: 600; line-height: 1.3; }

        /* ── Revenue This Month highlight ── */
        .dash-month-card {
            background: linear-gradient(135deg, #f0faf5, #e8f4fd);
            border-radius: 16px; padding: 1.1rem 1.25rem;
            border: 1.5px solid #d8f3dc;
            display: flex; align-items: center; gap: 1rem;
        }
        .dash-month-icon {
            width: 50px; height: 50px; border-radius: 15px;
            background: linear-gradient(135deg, #2d6a4f, #1e6091);
            display: flex; align-items: center; justify-content: center;
            font-size: 1.3rem; color: #fff; flex-shrink: 0;
            box-shadow: 0 4px 14px rgba(45,106,79,0.3);
        }
        .dash-month-val { font-size: 1.3rem; font-weight: 800; color: #1b4332; line-height: 1; }
        .dash-month-lbl { font-size: 0.72rem; color: #6c757d; margin-top: 2px; }
        .dash-month-growth {
            margin-left: auto; text-align: right;
        }
        .dash-month-pct {
            font-size: 1.1rem; font-weight: 800;
            display: flex; align-items: center; gap: 0.25rem;
        }

        /* ── Empty state ── */
        .dash-empty {
            text-align: center; padding: 2.5rem 1rem; color: #bbb;
        }
        .dash-empty i { font-size: 2.5rem; display: block; margin-bottom: 0.6rem; opacity: 0.4; }
        .dash-empty p { font-size: 0.82rem; margin: 0; }

        /* ── Responsive ── */
        @media (max-width: 768px) {
            .admin-sidebar { transform: translateX(-100%); }
            .admin-sidebar.show { transform: translateX(0); }
            .admin-main { margin-left: 0; }
            .dash-welcome { padding: 1.2rem 1.25rem; }
            .dash-welcome-title { font-size: 1.05rem; }
            .dash-welcome-fish { display: none; }
            .dash-stat-value { font-size: 1.25rem; }
            .dash-quick-actions { grid-template-columns: repeat(2, 1fr); }
        }
    </style>
</head>
<body>
