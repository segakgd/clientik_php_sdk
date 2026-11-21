<?php

declare(strict_types=1);

namespace Clientik\Sdk\Model;

enum AppointmentStatus: string
{
    case Planned = 'planned';
    case ConfirmationPending = 'confirmation_pending';
    case Done = 'done';
    case Cancelled = 'cancelled';
    case NoShow = 'no_show';
}
