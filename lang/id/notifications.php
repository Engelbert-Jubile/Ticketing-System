<?php

return [
    'categories' => [
        'ticket' => 'Tiket',
        'task' => 'Tugas',
        'project' => 'Proyek',
        'account' => 'Akun',
        'activity' => 'Aktivitas',
    ],
    'events' => [
        'created' => ':type baru',
        'assigned' => ':type ditugaskan kepada Anda',
        'cancelled' => ':type dibatalkan',
        'reminder' => 'Pengingat :type',
        'deadline_due' => ':type jatuh tempo dalam 24 jam',
        'deadline_overdue' => ':type melewati tenggat',
    ],
    'status_events' => [
        'new' => ':type kembali ke status Baru',
        'in_progress' => ':type sedang dikerjakan',
        'confirmation' => ':type menunggu konfirmasi',
        'revision' => ':type perlu revisi',
        'on_hold' => ':type ditunda',
        'done' => ':type selesai',
    ],
    'status_transition' => 'Status berubah dari :from ke :to',
    'initial_status' => 'Status awal: :status',
    'status' => 'Status: :status',
    'system' => 'Sistem',
    'open' => [
        'ticket' => 'Buka tiket',
        'task' => 'Buka tugas',
        'project' => 'Buka proyek',
        'account' => 'Buka akun',
        'activity' => 'Buka',
        'task_report' => 'Buka daftar tugas',
        'project_report' => 'Buka daftar proyek',
    ],
    'routed_message' => 'Ticket ":title" diarahkan menjadi :type.',
    'follow_up' => 'Permintaan tindak lanjut untuk tiket :number',
];
