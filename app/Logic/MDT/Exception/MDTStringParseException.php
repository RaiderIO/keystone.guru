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
 * @since 11/11/2023
 */
class MDTStringParseException extends Exception implements ConvertsToHttpExceptionInterface
{
    public function toHttpException(): HttpException
    {
        return new HttpException(StatusCode::BAD_REQUEST, $this->getUserMessage(), $this);
    }

    /**
     * What the user is told about the string they pasted.
     */
    protected function getUserMessage(): string
    {
        return __('controller.mdtimport.error.mdt_string_parsing_failed');
    }
}
