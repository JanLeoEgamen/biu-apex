<?php

// The MergePoint API, ported from the team's Apps Scripts. The farm list here is the only one the
// app reads (daily operations add CEBU, in `daily_jobs`); Role::PERMISSIONS spells their permissions out.
return [
    'base_url' => env('MERGEPOINT_BASE_URL', 'https://mergepoint.bvapcloud.com/api/v1'),
    'client_id' => env('MERGEPOINT_CLIENT_ID'),
    'client_secret' => env('MERGEPOINT_CLIENT_SECRET'),
    'connection' => env('MERGEPOINT_CONNECTION', 'farm_live'),

    // true = send nothing to MergePoint. Only the starting value: once System Configuration is saved,
    // its Test mode switch wins (MergePoint::testMode()).
    'test_mode' => (bool) env('MERGEPOINT_TEST_MODE', true),

    // Decides which year and month a run syncs.
    'timezone' => env('MERGEPOINT_TIMEZONE', 'Asia/Manila'),

    'tabs' => [
        'white' => 'EPP_WHITE_DATASHEET',
        'brown' => 'EPP_BROWN_DATASHEET',
    ],

    // Farm => EPP colours it does not have for now: not shown, run or scheduled.
    'missing_tabs' => [
        'splf' => ['brown'],
        'vlf' => ['brown'],
    ],

    // Farm planning: one tab, and its own sheet per farm (the farms are the keys of `farms`).
    'planning_tab' => 'FARM_DATASHEET',

    'planning_sheets' => [
        'mplf' => env('FARM_PLANNING_MPLF_GOOGLE_SHEET_ID'),
        'clf' => env('FARM_PLANNING_CLF_GOOGLE_SHEET_ID'),
        'rmf' => env('FARM_PLANNING_RMF_GOOGLE_SHEET_ID'),
        'mrlf' => env('FARM_PLANNING_MRLF_GOOGLE_SHEET_ID'),
        'splf' => env('FARM_PLANNING_SPLF_GOOGLE_SHEET_ID'),
        'vlf' => env('FARM_PLANNING_VLF_GOOGLE_SHEET_ID'),
    ],

    // Daily farm operations: its sheets, keyed by their .env names, then the jobs in the script's order
    // (farm = whose permission it needs, tab = the sheet's tab, sheet = a key of `daily_sheets`).
    'daily_sheets' => [
        'DAILY_FARM_GOOGLE_SHEET_ID' => env('DAILY_FARM_GOOGLE_SHEET_ID'),
        'MPLF_H1_10_GOOGLE_SHEET_ID' => env('MPLF_H1_10_GOOGLE_SHEET_ID'),
        'MPLF_H11_20_GOOGLE_SHEET_ID' => env('MPLF_H11_20_GOOGLE_SHEET_ID'),
    ],

    'daily_jobs' => [
        'rmf' => ['label' => 'RMF', 'farm' => 'rmf', 'tab' => 'RMF', 'sheet' => 'DAILY_FARM_GOOGLE_SHEET_ID'],
        'mrlf' => ['label' => 'MRLF', 'farm' => 'mrlf', 'tab' => 'MRLF', 'sheet' => 'DAILY_FARM_GOOGLE_SHEET_ID'],
        'vlf' => ['label' => 'VLF', 'farm' => 'vlf', 'tab' => 'VLF', 'sheet' => 'DAILY_FARM_GOOGLE_SHEET_ID'],
        'clf' => ['label' => 'CLF', 'farm' => 'clf', 'tab' => 'CLF', 'sheet' => 'DAILY_FARM_GOOGLE_SHEET_ID'],
        'splf' => ['label' => 'SPLF', 'farm' => 'splf', 'tab' => 'SPLF', 'sheet' => 'DAILY_FARM_GOOGLE_SHEET_ID'],
        'cebu' => ['label' => 'CEBU', 'farm' => 'cebu', 'tab' => 'CEBU', 'sheet' => 'DAILY_FARM_GOOGLE_SHEET_ID'],
        'mplf-h1-10' => ['label' => 'MPLF H1-10', 'farm' => 'mplf', 'tab' => 'MPLF', 'sheet' => 'MPLF_H1_10_GOOGLE_SHEET_ID'],
        'mplf-h11-20' => ['label' => 'MPLF H11-20', 'farm' => 'mplf', 'tab' => 'MPLF', 'sheet' => 'MPLF_H11_20_GOOGLE_SHEET_ID'],
    ],

    // Farm => its EPP Google Sheet id.
    'farms' => [
        'mplf' => env('EPP_MPLF_GOOGLE_SHEET_ID'),
        'clf' => env('EPP_CLF_GOOGLE_SHEET_ID'),
        'rmf' => env('EPP_RMF_GOOGLE_SHEET_ID'),
        'mrlf' => env('EPP_MRLF_GOOGLE_SHEET_ID'),
        'splf' => env('EPP_SPLF_GOOGLE_SHEET_ID'),
        'vlf' => env('EPP_VLF_GOOGLE_SHEET_ID'),
    ],
];
