<?php

namespace App\Enums;

/**
 * Where an upload is: the browser is sending it, the server is converting it, it is ready
 * to show, or it could not be used (the reason is kept on the row).
 */
enum MediaStatus: string
{
    case Uploading = 'uploading';
    case Processing = 'processing';
    case Ready = 'ready';
    case Failed = 'failed';
}
