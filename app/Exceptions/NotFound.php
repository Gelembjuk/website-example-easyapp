<?php

namespace App\Exceptions;

/** HTTP 404: Controllers\Base shows the error page with this code. */
class NotFound extends \Gelembjuk\EasyApp\Exceptions\Exception {
    public function __construct($message = '')
    {
        parent::__construct($message ?: 'Not found', 404);
    }
}
