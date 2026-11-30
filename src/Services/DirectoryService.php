<?php

namespace Koderia\GoogleWorkspace\Services;

use Google\Client as GoogleClient;
use Google\Service\Directory;
use Illuminate\Support\Facades\Log;
use Throwable;

class DirectoryService
{
    protected Directory $service;

    public function __construct(
        protected GoogleClient $client,
        protected bool $logging = true,
        ?Directory $service = null
    ) {
        $this->service = $service ?? new Directory($this->client);
    }

    public function getUser(string $email): ?Directory\User
    {
        try {
            return $this->service->users->get($email);
        } catch (Throwable $e) {
            $this->logError("Google Directory getUser error for [{$email}]: {$e->getMessage()}");
            return null;
        }
    }

    public function listUsersByDomains(array $domains): array
    {
        $map = [];

        foreach ($domains as $domain) {
            $pageToken = null;
            do {
                try {
                    $params = [
                        'domain'     => $domain,
                        'maxResults' => 500,
                    ];
                    if ($pageToken) {
                        $params['pageToken'] = $pageToken;
                    }

                    $results = $this->service->users->listUsers($params);
                    foreach ($results->getUsers() as $user) {
                        $primaryEmail = strtolower((string) $user->getPrimaryEmail());
                        $map[$primaryEmail] = [
                            'id'          => $user->getId(),
                            'email'       => $user->getPrimaryEmail(),
                            'name'        => $user->getName()?->getFullName(),
                            'firstName'   => $user->getName()?->getGivenName(),
                            'lastName'    => $user->getName()?->getFamilyName(),
                            'suspended'   => $user->getSuspended(),
                            'orgUnitPath' => $user->getOrgUnitPath(),
                        ];
                    }

                    $pageToken = $results->getNextPageToken();
                } catch (Throwable $e) {
                    $this->logError("Google Directory listUsers error for domain [{$domain}]: {$e->getMessage()}");
                    break;
                }
            } while ($pageToken);
        }

        return $map;
    }

    public function createUser(
        string $email,
        string $firstName,
        string $lastName,
        string $password,
        ?string $orgUnitPath = null,
        bool $changePasswordAtNextLogin = true,
        ?string $groupEmail = null
    ): Directory\User|false {
        try {
            $user = new Directory\User();
            $user->setPrimaryEmail($email);

            $name = new Directory\UserName();
            $name->setGivenName($firstName);
            $name->setFamilyName($lastName);
            $user->setName($name);

            $user->setPassword($password);
            $user->setChangePasswordAtNextLogin($changePasswordAtNextLogin);

            if (!empty($orgUnitPath)) {
                $user->setOrgUnitPath($orgUnitPath);
            }

            $created = $this->service->users->insert($user);
            $this->logInfo("Google Workspace user created: {$email}");

            if (!empty($groupEmail)) {
                $this->addMemberToGroup($email, $groupEmail);
            }

            return $created;
        } catch (Throwable $e) {
            $this->logError("Google Directory createUser error for [{$email}]: {$e->getMessage()}");
            return false;
        }
    }

    /**
     * Update arbitrary user attributes (firstName, lastName, password, changePasswordAtNextLogin, suspended, orgUnitPath, primaryEmail).
     */
    public function updateUser(string $email, array $attributes): Directory\User|false
    {
        try {
            $user = new Directory\User();

            if (isset($attributes['firstName']) || isset($attributes['lastName'])) {
                $existing = $this->getUser($email);
                $name = new Directory\UserName();
                $name->setGivenName($attributes['firstName'] ?? $existing?->getName()?->getGivenName() ?? '');
                $name->setFamilyName($attributes['lastName'] ?? $existing?->getName()?->getFamilyName() ?? '');
                $user->setName($name);
            }

            if (isset($attributes['primaryEmail'])) {
                $user->setPrimaryEmail($attributes['primaryEmail']);
            }

            if (isset($attributes['password'])) {
                $user->setPassword($attributes['password']);
            }

            if (array_key_exists('changePasswordAtNextLogin', $attributes)) {
                $user->setChangePasswordAtNextLogin((bool) $attributes['changePasswordAtNextLogin']);
            }

            if (array_key_exists('suspended', $attributes)) {
                $user->setSuspended((bool) $attributes['suspended']);
            }

            if (isset($attributes['orgUnitPath'])) {
                $user->setOrgUnitPath($attributes['orgUnitPath']);
            }

            $updated = $this->service->users->patch($email, $user);
            $this->logInfo("Google Workspace user updated: {$email}");

            return $updated;
        } catch (Throwable $e) {
            $this->logError("Google Directory updateUser error for [{$email}]: {$e->getMessage()}");
            return false;
        }
    }

    /**
     * Change a user's password directly in Google Workspace Directory.
     */
    public function changePassword(string $email, string $newPassword, bool $changePasswordAtNextLogin = false): bool
    {
        $result = $this->updateUser($email, [
            'password'                  => $newPassword,
            'changePasswordAtNextLogin' => $changePasswordAtNextLogin,
        ]);

        return $result !== false;
    }

    public function suspendUser(string $email): bool
    {
        return $this->updateUser($email, ['suspended' => true]) !== false;
    }

    public function unsuspendUser(string $email): bool
    {
        return $this->updateUser($email, ['suspended' => false]) !== false;
    }

    public function moveUserToOrgUnit(string $email, string $orgUnitPath): bool
    {
        return $this->updateUser($email, ['orgUnitPath' => $orgUnitPath]) !== false;
    }

    public function deleteUser(string $email): bool
    {
        try {
            $this->service->users->delete($email);
            $this->logInfo("Google Workspace user deleted: {$email}");
            return true;
        } catch (Throwable $e) {
            $this->logError("Google Directory deleteUser error for [{$email}]: {$e->getMessage()}");
            return false;
        }
    }

    /**
     * Sign out a user from all active Google sessions and reset sign-in cookies.
     */
    public function signOutUser(string $email): bool
    {
        try {
            $this->service->users->signOut($email);
            $this->logInfo("Google Workspace user signed out of all sessions: {$email}");
            return true;
        } catch (Throwable $e) {
            $this->logError("Google Directory signOutUser error for [{$email}]: {$e->getMessage()}");
            return false;
        }
    }

    public function addAlias(string $email, string $aliasEmail): bool
    {
        try {
            $alias = new Directory\Alias();
            $alias->setAlias($aliasEmail);
            $this->service->users_aliases->insert($email, $alias);
            $this->logInfo("Added alias {$aliasEmail} to {$email}");
            return true;
        } catch (Throwable $e) {
            $this->logError("Google Directory addAlias error for [{$email}]: {$e->getMessage()}");
            return false;
        }
    }

    public function removeAlias(string $email, string $aliasEmail): bool
    {
        try {
            $this->service->users_aliases->delete($email, $aliasEmail);
            $this->logInfo("Removed alias {$aliasEmail} from {$email}");
            return true;
        } catch (Throwable $e) {
            $this->logError("Google Directory removeAlias error for [{$email}]: {$e->getMessage()}");
            return false;
        }
    }

    public function listAliases(string $email): array
    {
        try {
            $response = $this->service->users_aliases->listUsersAliases($email);
            return array_map(fn($a) => $a->getAlias(), $response->getAliases() ?? []);
        } catch (Throwable $e) {
            $this->logError("Google Directory listAliases error for [{$email}]: {$e->getMessage()}");
            return [];
        }
    }

    public function createGroup(string $groupEmail, string $name, ?string $description = null): Directory\Group|false
    {
        try {
            $group = new Directory\Group();
            $group->setEmail($groupEmail);
            $group->setName($name);
            if ($description !== null) {
                $group->setDescription($description);
            }

            return $this->service->groups->insert($group);
        } catch (Throwable $e) {
            $this->logError("Google Directory createGroup error for [{$groupEmail}]: {$e->getMessage()}");
            return false;
        }
    }

    public function deleteGroup(string $groupEmail): bool
    {
        try {
            $this->service->groups->delete($groupEmail);
            return true;
        } catch (Throwable $e) {
            $this->logError("Google Directory deleteGroup error for [{$groupEmail}]: {$e->getMessage()}");
            return false;
        }
    }

    public function listGroupMembers(string $groupEmail): array
    {
        $members = [];
        $pageToken = null;

        do {
            try {
                $params = ['maxResults' => 200];
                if ($pageToken) {
                    $params['pageToken'] = $pageToken;
                }

                $response = $this->service->members->listMembers($groupEmail, $params);
                foreach ($response->getMembers() ?? [] as $member) {
                    $members[] = [
                        'id'    => $member->getId(),
                        'email' => $member->getEmail(),
                        'role'  => $member->getRole(),
                        'type'  => $member->getType(),
                    ];
                }
                $pageToken = $response->getNextPageToken();
            } catch (Throwable $e) {
                $this->logError("Google Directory listGroupMembers error for [{$groupEmail}]: {$e->getMessage()}");
                break;
            }
        } while ($pageToken);

        return $members;
    }

    public function addMemberToGroup(string $email, string $groupEmail, string $role = 'MEMBER'): bool
    {
        try {
            $member = new Directory\Member();
            $member->setEmail($email);
            $member->setRole($role);

            $this->service->members->insert($groupEmail, $member);
            $this->logInfo("Added {$email} to group {$groupEmail}");
            return true;
        } catch (Throwable $e) {
            $this->logError("Google Directory addMemberToGroup error [{$email} -> {$groupEmail}]: {$e->getMessage()}");
            return false;
        }
    }

    public function removeMemberFromGroup(string $email, string $groupEmail): bool
    {
        try {
            $this->service->members->delete($groupEmail, $email);
            $this->logInfo("Removed {$email} from group {$groupEmail}");
            return true;
        } catch (Throwable $e) {
            $this->logError("Google Directory removeMemberFromGroup error [{$email} -> {$groupEmail}]: {$e->getMessage()}");
            return false;
        }
    }

    public function listOrgUnits(string $customerId = 'my_customer', string $type = 'all'): array
    {
        try {
            $response = $this->service->orgunits->listOrgunits($customerId, ['type' => $type]);
            return array_map(fn($ou) => [
                'id'          => $ou->getOrgUnitId(),
                'name'        => $ou->getName(),
                'path'        => $ou->getOrgUnitPath(),
                'parentPath'  => $ou->getParentOrgUnitPath(),
                'description' => $ou->getDescription(),
            ], $response->getOrganizationUnits() ?? []);
        } catch (Throwable $e) {
            $this->logError("Google Directory listOrgUnits error: {$e->getMessage()}");
            return [];
        }
    }

    public function createOrgUnit(
        string $name,
        string $parentOrgUnitPath = '/',
        ?string $description = null,
        string $customerId = 'my_customer'
    ): Directory\OrgUnit|false {
        try {
            $ou = new Directory\OrgUnit();
            $ou->setName($name);
            $ou->setParentOrgUnitPath($parentOrgUnitPath);
            if ($description !== null) {
                $ou->setDescription($description);
            }

            return $this->service->orgunits->insert($customerId, $ou);
        } catch (Throwable $e) {
            $this->logError("Google Directory createOrgUnit error for [{$name}]: {$e->getMessage()}");
            return false;
        }
    }

    protected function logInfo(string $message): void
    {
        if ($this->logging) {
            Log::info($message);
        }
    }

    protected function logError(string $message): void
    {
        if ($this->logging) {
            Log::error($message);
        }
    }
}
