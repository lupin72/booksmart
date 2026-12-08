<?php

namespace App\Actions\Fortify;

use App\Concerns\PasswordValidationRules;
use App\Concerns\ProfileValidationRules;
use App\Identity\Application\StartPersonalWorkspace;
use App\Identity\Registration;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Laravel\Fortify\Contracts\CreatesNewUsers;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

class CreateNewUser implements CreatesNewUsers
{
    use PasswordValidationRules, ProfileValidationRules;

    public function __construct(
        private readonly Registration $registration,
        private readonly StartPersonalWorkspace $startPersonalWorkspace,
    ) {}

    /**
     * Validate and create a newly registered user with their personal Workspace.
     * On a self-hosted installation the first user becomes the Instance Admin.
     *
     * @param  array<string, string>  $input
     */
    public function create(array $input): User
    {
        Validator::make($input, [
            ...$this->profileRules(),
            'password' => $this->passwordRules(),
        ])->validate();

        return DB::transaction(function () use ($input): User {
            $this->registration->lock();

            if (! $this->registration->isOpen()) {
                throw new NotFoundHttpException;
            }

            $user = new User([
                'name' => $input['name'],
                'email' => $input['email'],
                'password' => $input['password'],
            ]);
            $user->forceFill(['is_instance_admin' => $this->registration->grantsInstanceAdmin()])->save();

            $this->startPersonalWorkspace->handle($user);

            return $user;
        });
    }
}
