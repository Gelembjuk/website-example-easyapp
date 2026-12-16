<?php

namespace App\Exceptions;

/** HTTP 403: Controllers\Base shows the error page with this code. */
class Forbidden extends \Gelembjuk\EasyApp\Exceptions\Exception {
    public function __construct($message = '')
    {
        parent::__construct($message ?: 'Forbidden', 403);
    }
}
