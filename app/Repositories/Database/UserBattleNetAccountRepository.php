<?php

namespace App\Repositories\Database;

use App\Models\UserBattleNetAccount;
use App\Repositories\Interfaces\UserBattleNetAccountRepositoryInterface;

class UserBattleNetAccountRepository extends DatabaseRepository implements UserBattleNetAccountRepositoryInterface
{
    public function __construct()
    {
        parent::__construct(UserBattleNetAccount::class);
    }
}
