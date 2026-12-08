<?php

declare(strict_types=1);

namespace AreskiPeniche\InterShield\Services;

use CodeIgniter\I18n\Time;
use CodeIgniter\Shield\Authentication\Authenticators\Session;
use CodeIgniter\Shield\Entities\User;
use CodeIgniter\Shield\Models\UserIdentityModel;

/** Sends a one-time Shield magic link and requires a password update after login. */
final class ShieldAccessLinkService
{
    /** @return array{success: bool, message: string} */
    public function send(User $user): array
    {
        if (! setting('Auth.allowMagicLinkLogins')) {
            return ['success' => false, 'message' => 'Ative os links mágicos do Shield para enviar um link de acesso.'];
        }
        if (! $user->id || ! $user->email) {
            return ['success' => false, 'message' => 'O usuário precisa ter ID e e-mail válidos.'];
        }

        $identities = model(UserIdentityModel::class);
        $identities->deleteIdentitiesByType($user, Session::ID_TYPE_MAGIC_LINK);
        helper('text');
        $token = random_string('crypto', 20);
        $identityId = $identities->insert([
            'user_id' => $user->id,
            'type' => Session::ID_TYPE_MAGIC_LINK,
            'secret' => $token,
            'expires' => Time::now()->addSeconds((int) setting('Auth.magicLinkLifetime')),
        ]);
        if ($identityId === false) {
            return ['success' => false, 'message' => 'Não foi possível preparar o link de acesso.'];
        }

        helper('email');
        $request = service('request');
        $email = emailer(['mailType' => 'html'])
            ->setFrom(setting('Email.fromEmail'), setting('Email.fromName') ?? '')
            ->setTo($user->email)
            ->setSubject(lang('Auth.magicLinkSubject'))
            ->setMessage(view(setting('Auth.views')['magic-link-email'], [
                'token' => $token,
                'user' => $user,
                'ipAddress' => $request->getIPAddress(),
                'userAgent' => (string) $request->getUserAgent(),
                'date' => Time::now()->toDateTimeString(),
            ], ['debug' => false]));

        if ($email->send(false) === false) {
            $identities->delete($identityId);
            log_message('error', $email->printDebugger(['headers']));
            return ['success' => false, 'message' => 'Não foi possível enviar o link de acesso. Verifique a configuração de e-mail.'];
        }

        $email->clear();
        return ['success' => true, 'message' => 'Link de acesso enviado. O usuário deverá definir uma nova senha ao entrar.'];
    }
}
