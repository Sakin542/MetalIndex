<?php

namespace App\Enums;

/** What a phone sends, in the order in which the server takes it. */
enum FieldRecordKind: string
{
    case Visit = 'visit'; // start, pause, resume
    case Site = 'site'; // a proposed site
    case SiteProgress = 'site_status';
    case Sample = 'sample'; // with its containers and readings
    case Status = 'status';
    case Code = 'code';
    case Custody = 'custody';
    case Note = 'note';
    case Photo = 'photo';
    case Finish = 'finish';
    case Signature = 'signature';
}
