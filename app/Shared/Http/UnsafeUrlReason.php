<?php

namespace App\Shared\Http;

enum UnsafeUrlReason: string
{
    case Malformed = 'malformed';
    case NonHttpScheme = 'non_http_scheme';
    case CredentialsInUrl = 'credentials_in_url';
    case PortNotAllowed = 'port_not_allowed';
    case UnresolvableHost = 'unresolvable_host';
    case PrivateAddress = 'private_address';
}
