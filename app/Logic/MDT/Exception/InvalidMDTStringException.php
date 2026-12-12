<?php
/**
 * Created by PhpStorm.
 * User: wouterk
 * Date: 30-04-2021
 * Time: 11:10
 */

namespace App\Logic\MDT\Exception;

use App\Exceptions\Interfaces\ConvertsToHttpExceptionInterface;
use Exception;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Teapot\StatusCode;

/**
 * @author Wouter
 *
 * @since 30/04/2021
 */
class InvalidMDTStringException extends Exception implements ConvertsToHttpExceptionInterface
{
    public function toHttpException(): HttpException
    {
        return new HttpException(StatusCode::BAD_REQUEST, __('controller.mdtimport.error.mdt_string_format_not_recognized'), $this);
    }
}
