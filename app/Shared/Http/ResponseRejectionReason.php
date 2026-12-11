<?php

namespace App\Shared\Http;

enum ResponseRejectionReason: string
{
    case TooLarge = 'too_large';
    case ContentTypeNotAllowed = 'content_type_not_allowed';
    case TooManyRedirects = 'too_many_redirects';
}
