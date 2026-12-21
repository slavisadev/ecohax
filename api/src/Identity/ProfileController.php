<?php

namespace App\Identity;

use App\Billing\BillingService;
use App\Identity\Input\OnboardingInput;
use App\Identity\Input\PasswordInput;
use App\Identity\Input\ProfileInput;
use App\Shared\ApiException;
use App\Shared\Json;
use App\Shared\Security\AuthUser;
use Doctrine\DBAL\Connection;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Attribute\MapRequestPayload;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Core\Authentication\Token\Storage\TokenStorageInterface;
use Symfony\Component\Security\Http\Attribute\CurrentUser;

#[Route('/api/v1/me')]
final class ProfileController
{
    public function __construct(private readonly Connection $db, private readonly IdentityService $identity, private readonly BillingService $billing)
    {
    }

    #[Route('/profile', methods: ['GET'])]
    public function get(#[CurrentUser] AuthUser $me): Response
    {
        return Json::ok($this->view($me->id));
    }

    #[Route('/profile', methods: ['PATCH'])]
    public function update(#[CurrentUser] AuthUser $me, #[MapRequestPayload] ProfileInput $in): Response
    {
        $set = [];
        if (null !== $in->displayName) {
            $set['display_name'] = trim($in->displayName);
        }
        if (null !== $in->bio) {
            $set['bio'] = '' === trim($in->bio) ? null : trim($in->bio);
        }
        if (null !== $in->country) {
            $set['country'] = $in->country;
        }
        if (null !== $in->locale) {
            $set['locale'] = $in->locale;
        }
        if (null !== $in->timezone) {
            $set['timezone'] = IdentityService::validZone($in->timezone);
        }
        if (null !== $in->visibility) {
            $set['visibility'] = $in->visibility;
        }
        $sql = implode('', array_map(fn ($c) => "$c = :$c, ", array_keys($set)));
        $this->db->executeStatement("update user_profiles set {$sql}updated_at = now() where user_id = :id", $set + ['id' => $me->id]);

        return Json::ok($this->view($me->id));
    }

    #[Route('/onboarding', methods: ['POST'])]
    public function onboarding(#[CurrentUser] AuthUser $me, #[MapRequestPayload] OnboardingInput $in): Response
    {
        $this->db->executeStatement(
            'update user_profiles set lifestyle = ?, starter_categories = ?, onboarded_at = coalesce(onboarded_at, now()), updated_at = now()
             where user_id = ?',
            [Json::encode(Json::map($in->lifestyle ?? [])), implode(',', $in->starterCategories ?? []), $me->id],
        );

        return Json::ok($this->view($me->id));
    }

    #[Route('', methods: ['DELETE'])]
    public function delete(#[CurrentUser] AuthUser $me, #[MapRequestPayload] PasswordInput $in, Request $request, TokenStorageInterface $tokens): Response
    {
        $this->identity->deleteAccount($me->id, $in->password);
        if ($request->hasSession()) {
            $request->getSession()->invalidate();
        }
        $tokens->setToken(null);

        return Json::noContent();
    }

    private function view(int $userId): array
    {
        $r = $this->db->fetchAssociative(
            'select u.email, u.username, u.role, u.password_hash, p.* from users u join user_profiles p on p.user_id = u.id where u.id = ?', [$userId]);
        if (!$r) {
            throw ApiException::notFound('Profile');
        }

        return [
            'email' => $r['email'],
            'username' => $r['username'],
            'displayName' => $r['display_name'],
            'bio' => $r['bio'],
            'country' => $r['country'],
            'locale' => $r['locale'],
            'timezone' => $r['timezone'],
            'visibility' => $r['visibility'],
            'lifestyle' => Json::decodeObject($r['lifestyle']),
            'starterCategories' => $this->identity->starterCategories($userId),
            'onboarded' => null !== $r['onboarded_at'],
            'role' => $r['role'],
            'premium' => $this->billing->isPremium($userId),
            'hasPassword' => !str_starts_with($r['password_hash'], '!'),
            'guest' => str_ends_with($r['email'], '@'.IdentityService::GUEST_DOMAIN),
        ];
    }
}
