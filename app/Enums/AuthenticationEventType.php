<?php

namespace App\Enums;

enum AuthenticationEventType: string
{
    case Success = 'success';
    case Failed = 'failed';
    case Logout = 'logout';
}
