<?php

namespace App\Enums;

/** Où en est une publication de la file. */
enum SocialPublicationStatus: string
{
    /** Proposée par un agent : attend la validation du développeur. */
    case Draft = 'draft';

    /** Validée : partira à sa date. */
    case Scheduled = 'scheduled';

    case Published = 'published';

    case Failed = 'failed';

    case Cancelled = 'cancelled';
}
