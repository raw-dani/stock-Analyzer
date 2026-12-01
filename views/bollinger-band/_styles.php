<?php

declare(strict_types=1);

/**
 * Stylesheet terisolasi untuk modul Bollinger Bands (/bollinger-band/*).
 * Mengacu pada desain bersih RSI Strategy: keterbacaan teks tinggi (kontras Slate 700-900),
 * tipografi nyaman, jarak kolom lapang pada desktop maupun mobile, dan stat tile rapi.
 */
?>
<style>
.bb-page {
    color: #1e293b;
    font-size: 0.9375rem;
    line-height: 1.55;
}

/* Teks sekunder berkontras tinggi di atas permukaan putih/terang */
.bb-page .text-muted,
.bb-page .bb-subtext {
    color: #475569 !important;
}

.bb-page .bb-label {
    color: #334155;
    font-size: 0.8125rem;
    font-weight: 600;
    letter-spacing: 0.01em;
}

.bb-page .bb-num {
    font-variant-numeric: tabular-nums;
}

/* Grid dengan jarak antar kolom & baris yang lega di desktop maupun mobile */
.bb-page .bb-grid-wide {
    --bs-gutter-x: 1.25rem;
    --bs-gutter-y: 1.15rem;
}

@media (min-width: 768px) {
    .bb-page .bb-grid-wide {
        --bs-gutter-x: 1.65rem;
        --bs-gutter-y: 1.45rem;
    }
}

/* KPI Card polish */
.bb-page .kpi-card-unified .card-body {
    padding: 1.15rem 1.25rem;
}

@media (min-width: 768px) {
    .bb-page .kpi-card-unified .card-body {
        padding: 1.3rem 1.4rem;
    }
}

.bb-page .kpi-label {
    font-size: 0.76rem;
    font-weight: 700;
    letter-spacing: 0.045em;
}

.bb-page .kpi-value {
    font-size: 1.7rem;
    font-weight: 800;
    line-height: 1.15;
    letter-spacing: -0.025em;
    font-variant-numeric: tabular-nums;
}

.bb-page .kpi-subtext {
    font-size: 0.8125rem;
    font-weight: 600;
    line-height: 1.4;
}

/* Preset Filter Pills */
.bb-page .bb-preset-bar {
    gap: 0.6rem !important;
    padding: 0.9rem 1.15rem !important;
}

@media (min-width: 768px) {
    .bb-page .bb-preset-bar {
        padding: 1rem 1.4rem !important;
        gap: 0.65rem !important;
    }
}

.bb-page .preset-pill {
    font-size: 0.8125rem !important;
    padding: 0.42rem 0.95rem !important;
    line-height: 1.3;
}

/* Data Tables: Jarak antar kolom lebar di desktop maupun mobile */
.bb-page .table-responsive {
    -webkit-overflow-scrolling: touch;
}

.bb-page .bb-table {
    width: 100%;
    border-collapse: separate;
    border-spacing: 0;
    margin-bottom: 0;
}

.bb-page .bb-table thead th {
    background-color: #f8fafc;
    color: #334155;
    font-size: 0.76rem;
    font-weight: 700;
    text-transform: uppercase;
    letter-spacing: 0.045em;
    padding: 0.95rem 1.15rem;
    border-bottom: 1px solid #e2e8f0;
    white-space: nowrap;
    vertical-align: middle;
}

.bb-page .bb-table tbody td {
    padding: 1rem 1.15rem;
    font-size: 0.875rem;
    line-height: 1.5;
    color: #1e293b;
    border-bottom: 1px solid #eef2f6;
    vertical-align: middle;
}

.bb-page .bb-table thead th:first-child,
.bb-page .bb-table tbody td:first-child {
    padding-left: 1.25rem;
}

.bb-page .bb-table thead th:last-child,
.bb-page .bb-table tbody td:last-child {
    padding-right: 1.25rem;
}

@media (min-width: 992px) {
    .bb-page .bb-table thead th {
        padding: 1rem 1.4rem;
        font-size: 0.78rem;
    }

    .bb-page .bb-table tbody td {
        padding: 1.1rem 1.4rem;
        font-size: 0.9rem;
    }

    .bb-page .bb-table thead th:first-child,
    .bb-page .bb-table tbody td:first-child {
        padding-left: 1.6rem;
    }

    .bb-page .bb-table thead th:last-child,
    .bb-page .bb-table tbody td:last-child {
        padding-right: 1.6rem;
    }
}

.bb-page .bb-table tbody tr:hover {
    background-color: #f8fafc;
}

/* Stat Tile bersih untuk Kalkulator, Sweep Scorecard & Cross-Timeframe */
.bb-page .bb-stat-tile {
    background-color: #f8fafc;
    border: 1px solid #e2e8f0;
    border-radius: 0.75rem;
    padding: 1rem 1.15rem;
    height: 100%;
    transition: border-color 0.15s ease, box-shadow 0.15s ease;
}

.bb-page .bb-stat-tile:hover {
    border-color: #cbd5e1;
}

.bb-page .bb-stat-tile-active {
    background-color: #ffffff;
    border: 2px solid #4f46e5;
    box-shadow: 0 2px 8px rgba(79, 70, 229, 0.08);
}

/* Checklist spacing */
.bb-page .bb-checklist .list-group-item {
    padding: 0.9rem 0;
    gap: 1.15rem;
    line-height: 1.5;
}

/* Clean Card Headers */
.bb-page .bb-card-header {
    padding: 1rem 1.25rem;
    background-color: #ffffff;
    border-bottom: 1px solid #e2e8f0;
}

@media (min-width: 768px) {
    .bb-page .bb-card-header {
        padding: 1.1rem 1.5rem;
    }
}

/* Badge readability lift (minimal ~12px) */
.bb-page .badge-readable {
    font-size: 0.76rem !important;
    padding: 0.34rem 0.62rem !important;
    line-height: 1.25;
}

.bb-page .bb-micro-note {
    font-size: 0.8rem;
    line-height: 1.45;
    color: #475569;
}

/* Mobile touch-friendly adjustments */
@media (max-width: 767.98px) {
    .bb-page .app-hero-title {
        font-size: 1.35rem;
    }

    .bb-page .app-hero-desc {
        font-size: 0.875rem;
        line-height: 1.55;
    }

    .bb-page .btn-sm,
    .bb-page .btn-tf {
        min-height: 36px;
        display: inline-flex;
        align-items: center;
        justify-content: center;
    }
}
</style>
