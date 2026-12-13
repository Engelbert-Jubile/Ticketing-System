<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\Pivot;

class TicketAssignee extends Pivot
{
    protected $table = 'ticket_assignees';
}
