<?php

return [
    'categories' => [
        'ticket' => 'Ticket',
        'task' => 'Task',
        'project' => 'Project',
        'account' => 'Account',
        'activity' => 'Activity',
    ],
    'events' => [
        'created' => 'New :type',
        'assigned' => ':type assigned to you',
        'cancelled' => ':type cancelled',
        'reminder' => ':type reminder',
        'deadline_due' => ':type due within 24 hours',
        'deadline_overdue' => ':type overdue',
    ],
    'open' => [
        'ticket' => 'Open ticket',
        'task' => 'Open task',
        'project' => 'Open project',
        'account' => 'Open account',
        'activity' => 'Open',
        'task_report' => 'Open task list',
        'project_report' => 'Open project list',
    ],
    'routed_message' => 'Ticket ":title" was routed to :type.',
    'follow_up' => 'Follow-up requested for ticket :number',
];
