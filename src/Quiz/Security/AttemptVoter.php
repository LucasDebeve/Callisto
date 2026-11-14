<?php

declare(strict_types=1);

namespace App\Quiz\Security;

use App\Account\Entity\User;
use App\Quiz\Entity\Attempt;
use Symfony\Component\Security\Core\Authentication\Token\TokenInterface;
use Symfony\Component\Security\Core\Authorization\Voter\Vote;
use Symfony\Component\Security\Core\Authorization\Voter\Voter;

/**
 * S7 / S10 : une tentative n'est lisible et modifiable que par l'élève qui l'a commencée ;
 * l'enseignant de sa classe peut la consulter (journal, correction), jamais la modifier.
 *
 * @extends Voter<string, Attempt>
 */
final class AttemptVoter extends Voter
{
    public const OWN = 'ATTEMPT_OWN';
    public const REVIEW = 'ATTEMPT_REVIEW';

    protected function supports(string $attribute, mixed $subject): bool
    {
        return \in_array($attribute, [self::OWN, self::REVIEW], true) && $subject instanceof Attempt;
    }

    protected function voteOnAttribute(string $attribute, mixed $subject, TokenInterface $token, ?Vote $vote = null): bool
    {
        $user = $token->getUser();

        if (!$user instanceof User) {
            return false;
        }
        if (self::REVIEW === $attribute) {
            return $user->isTeacher() && $subject->getStudent()->getSchoolClass()?->getTeacher()->getId() === $user->getId();
        }

        return $user->isStudent() && $subject->isOwnedBy($user);
    }
}
