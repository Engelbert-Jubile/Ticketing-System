<?php

return [
    'types' => [
        'ticket' => 'Tiket',
        'task' => 'Tugas',
        'project' => 'Proyek',
        'account' => 'Akun',
    ],
    'greeting' => 'Halo :name',
    'colleague' => 'Rekan',
    'summary' => 'Ringkasan:',
    'related' => 'Terkait:',
    'action' => 'Lihat :type',
    'regards' => 'Salam,',
    'disclaimer' => 'Pemberitahuan: Email ini beserta lampirannya hanya ditujukan kepada penerima yang tercantum dan dapat memuat informasi yang bersifat istimewa atau rahasia. Jika Anda menerima email ini karena kesalahan, segera beri tahu pengirim dan hapus email ini. Penggunaan, penyebaran, distribusi, atau penyalinan tanpa izin dilarang.',
    'fields' => [
        'title' => 'Judul',
        'number' => 'Nomor :item',
        'status' => 'Status',
        'priority' => 'Prioritas',
        'deadline' => 'Tenggat',
        'requester' => 'Pemohon',
        'agent' => 'Penerima',
        'assignees' => 'Penanggung jawab',
        'start' => 'Tanggal mulai',
        'end' => 'Tanggal selesai',
        'username' => 'Nama pengguna',
        'changed_at' => 'Diubah pada',
    ],
    'events' => [
        'created' => [
            'subject' => ':type Baru: :title',
            'intro' => ':Type berikut telah dibuat dan memerlukan perhatian Anda.',
        ],
        'assigned' => [
            'subject' => 'Penugasan :item: :title',
            'intro' => 'Anda telah ditugaskan untuk menangani :item berikut.',
        ],
        'reminder' => [
            'subject' => 'Pengingat :item: :title',
            'intro' => 'Ini adalah pengingat otomatis untuk :item berikut.',
            'remark' => 'Tinjau :item ini dan perbarui statusnya bila perlu.',
        ],
        'cancelled' => [
            'subject' => ':Type dibatalkan: :title',
            'intro' => ':Type berikut telah dibatalkan.',
            'remark' => 'Email ini mengonfirmasi pembatalan.',
        ],
        'password_changed' => [
            'subject' => 'Konfirmasi perubahan kata sandi',
            'intro' => 'Kata sandi akun Anda telah diperbarui.',
            'remark' => 'Jika Anda tidak melakukan perubahan ini, segera hubungi administrator.',
        ],
    ],
];
