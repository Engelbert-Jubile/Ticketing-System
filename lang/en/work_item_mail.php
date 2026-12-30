<?php

return [
    'types' => [
        'ticket' => 'Ticket',
        'task' => 'Task',
        'project' => 'Project',
        'account' => 'Account',
    ],
    'greeting' => 'Hello :name',
    'colleague' => 'there',
    'summary' => 'Summary:',
    'related' => 'Related:',
    'action' => 'View :type',
    'regards' => 'Best regards,',
    'disclaimer' => 'Notice: This email and any attachments are intended solely for the named recipient and may contain privileged or confidential information. If you received this email in error, notify the sender immediately and delete it. Unauthorized use, dissemination, distribution, or copying is prohibited.',
    'fields' => [
        'title' => 'Title',
        'number' => ':type number',
        'status' => 'Status',
        'priority' => 'Priority',
        'deadline' => 'Deadline',
        'requester' => 'Requester',
        'agent' => 'Agent',
        'assignees' => 'Assigned to',
        'start' => 'Start date',
        'end' => 'End date',
        'username' => 'Username',
        'changed_at' => 'Changed on',
    ],
    'events' => [
        'created' => [
            'subject' => 'New :type: :title',
            'intro' => 'The following :item has been created and requires your attention.',
        ],
        'assigned' => [
            'subject' => ':type assignment: :title',
            'intro' => 'You have been assigned to the following :item.',
        ],
        'reminder' => [
            'subject' => ':type reminder: :title',
            'intro' => 'This is an automated reminder for the following :item.',
            'remark' => 'Review the :item and update its status when appropriate.',
        ],
        'cancelled' => [
            'subject' => ':type cancelled: :title',
            'intro' => 'The following :item has been cancelled.',
            'remark' => 'This message confirms the cancellation.',
        ],
        'password_changed' => [
            'subject' => 'Password change confirmation',
            'intro' => 'Your account password has been updated.',
            'remark' => 'If you did not make this change, contact your administrator immediately.',
        ],
    ],
];
