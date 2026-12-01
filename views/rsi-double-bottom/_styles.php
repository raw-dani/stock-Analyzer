<?php

declare(strict_types=1);

/**
 * Stylesheet terisolasi untuk modul RSI Strategy & Double Bottom (/rsi-double-bottom/*).
 * Fokus: keterbacaan teks tinggi (kontras Slate 700-900), ukuran huruf nyaman,
 * jarak kolom lapang pada desktop maupun mobile, dan kartu clean tanpa sesak.
 */
?>
<style>
.rsi-page {
    color: #1e293b;
    font-size: 0.9375rem;
    line-height: 1.55;
}

/* Pastikan teks sekunder tetap berkontras tinggi di atas kartu putih/terang */
.rsi-page .text-muted,
.rsi-page .rsi-subtext {
    color: #475569 !important;
}

.rsi-page .rsi-label {
    color: #334155;
    font-size: 0.8125rem;
    font-weight: 600;
    letter-spacing: 0.01em;
}

.rsi-page .rsi-num {
    font-variant-numeric: tabular-nums;
}

/* Grid dengan jarak antar kolom & baris yang lega di desktop & mobile */
.rsi-page .rsi-grid-wide {
    --bs-gutter-x: 1.25rem;
    --bs-gutter-y: 1.15rem;
}

@media (min-width: 768px) {
    .rsi-page .rsi-grid-wide {
        --bs-gutter-x: 1.65rem;
        --bs-gutter-y: 1.45rem;
    }
}

/* KPI Card polish */
.rsi-page .kpi-card-unified .card-body {
    padding: 1.15rem 1.25rem;
}

@media (min-width: 768px) {
    .rsi-page .kpi-card-unified .card-body {
        padding: 1.3rem 1.45rem;
    }
}

.rsi-page .kpi-card-label {
    font-size: 0.76rem;
    font-weight: 700;
    text-transform: uppercase;
    letter-spacing: 0.05em;
    color: #334155;
    margin-bottom: 0.45rem;
}

.rsi-page .kpi-card-value {
    font-size: 1.75rem;
    font-weight: 800;
    line-height: 1.15;
    letter-spacing: -0.025em;
    font-variant-numeric: tabular-nums;
}

.rsi-page .kpi-card-sub {
    font-size: 0.8125rem;
    font-weight: 600;
    line-height: 1.4;
}

/* Filter Preset Pills */
.rsi-page .rsi-preset-bar {
    gap: 0.6rem !important;
    padding: 0.9rem 1.15rem !important;
}

@media (min-width: 768px) {
    .rsi-page .rsi-preset-bar {
        padding: 1rem 1.4rem !important;
        gap: 0.65rem !important;
    }
}

.rsi-page .preset-pill {
    font-size: 0.8125rem !important;
    padding: 0.42rem 0.95rem !important;
    line-height: 1.3;
}

/* Data Tables: Jarak antar kolom lebar di desktop maupun mobile */
.rsi-page .table-responsive {
    -webkit-overflow-scrolling: touch;
}

.rsi-page .rsi-table {
    width: 100%;
    border-collapse: separate;
    border-spacing: 0;
    margin-bottom: 0;
}

.rsi-page .rsi-table thead th {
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

.rsi-page .rsi-table tbody td {
    padding: 1rem 1.15rem;
    font-size: 0.875rem;
    line-height: 1.5;
    color: #1e293b;
    border-bottom: 1px solid #eef2f6;
    vertical-align: middle;
}

.rsi-page .rsi-table thead th:first-child,
.rsi-page .rsi-table tbody td:first-child {
    padding-left: 1.25rem;
}

.rsi-page .rsi-table thead th:last-child,
.rsi-page .rsi-table tbody td:last-child {
    padding-right: 1.25rem;
}

@media (min-width: 992px) {
    .rsi-page .rsi-table thead th {
        padding: 1rem 1.4rem;
        font-size: 0.78rem;
    }

    .rsi-page .rsi-table tbody td {
        padding: 1.1rem 1.4rem;
        font-size: 0.9rem;
    }

    .rsi-page .rsi-table thead th:first-child,
    .rsi-page .rsi-table tbody td:first-child {
        padding-left: 1.6rem;
    }

    .rsi-page .rsi-table thead th:last-child,
    .rsi-page .rsi-table tbody td:last-child {
        padding-right: 1.6rem;
    }
}

.rsi-page .rsi-table tbody tr:hover {
    background-color: #f8fafc;
}

/* Key-Value Table untuk Detail Rekomendasi */
.rsi-page .rsi-kv-table {
    width: 100%;
    margin-bottom: 0;
}

.rsi-page .rsi-kv-table td {
    padding: 0.9rem 0.85rem;
    vertical-align: middle;
    line-height: 1.45;
}

.rsi-page .rsi-kv-table td:first-child {
    padding-left: 0.5rem;
    padding-right: 1.25rem;
    font-size: 0.875rem;
    color: #334155;
    font-weight: 600;
}

.rsi-page .rsi-kv-table td:last-child {
    padding-left: 1rem;
    padding-right: 0.5rem;
}

@media (max-width: 575.98px) {
    .rsi-page .rsi-kv-table td {
        padding: 0.85rem 0.5rem;
    }

    .rsi-page .rsi-kv-table td:first-child {
        padding-right: 0.9rem;
        font-size: 0.84rem;
    }

    .rsi-page .rsi-kv-table td:last-child {
        padding-left: 0.65rem;
    }
}

/* Stat Tile bersih untuk Kalkulator & Cross-Timeframe */
.rsi-page .rsi-stat-tile {
    background-color: #f8fafc;
    border: 1px solid #e2e8f0;
    border-radius: 0.75rem;
    padding: 1rem 1.15rem;
    height: 100%;
    transition: border-color 0.15s ease, box-shadow 0.15s ease;
}

.rsi-page .rsi-stat-tile:hover {
    border-color: #cbd5e1;
}

.rsi-page .rsi-stat-tile-active {
    background-color: #ffffff;
    border: 2px solid #4f46e5;
    box-shadow: 0 2px 8px rgba(79, 70, 229, 0.08);
}

/* Checklist list spacing */
.rsi-page .rsi-checklist .list-group-item {
    padding: 0.9rem 0;
    gap: 1.15rem;
    line-height: 1.5;
}

/* Clean Card Headers */
.rsi-page .rsi-card-header {
    padding: 1rem 1.25rem;
    background-color: #ffffff;
    border-bottom: 1px solid #e2e8f0;
}

@media (min-width: 768px) {
    .rsi-page .rsi-card-header {
        padding: 1.1rem 1.5rem;
    }
}

/* Badge readability lift (minimal 12px) */
.rsi-page .badge-readable {
    font-size: 0.76rem !important;
    padding: 0.34rem 0.62rem !important;
    line-height: 1.25;
}

.rsi-page .rsi-micro-note {
    font-size: 0.8rem;
    line-height: 1.45;
    color: #475569;
}

/* Mobile touch-friendly controls */
@media (max-width: 767.98px) {
    .rsi-page .app-hero-title {
        font-size: 1.35rem;
    }

    .rsi-page .app-hero-desc {
        font-size: 0.875rem;
        line-height: 1.55;
    }

    .rsi-page .btn-sm,
    .rsi-page .btn-tf {
        min-height: 36px;
        display: inline-flex;
        align-items: center;
        justify-content: center;
    }
}
</style>
