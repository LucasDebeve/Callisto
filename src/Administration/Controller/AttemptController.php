<?php

declare(strict_types=1);

namespace App\Administration\Controller;

use App\Account\Repository\SchoolClassRepository;
use App\Quiz\Entity\Attempt;
use App\Quiz\Repository\AttemptEventRepository;
use App\Quiz\Repository\AttemptRepository;
use App\Quiz\Security\AttemptVoter;
use App\Quiz\Service\AttemptReview;
use App\Referential\Service\ReferentialCatalog;
use Symfony\Bridge\Doctrine\Attribute\MapEntity;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;

/**
 * Tentatives de QCM vues par l'enseignant : ce que l'élève a vu, ses réponses, ses temps et le journal.
 * Les indices sont à interpréter, jamais une preuve ; ils ne modifient ni la correction ni les validations.
 */
#[IsGranted('ROLE_TEACHER')]
final class AttemptController extends TeacherController
{
    #[Route('/enseignant/tentatives', name: 'teacher_attempts', methods: ['GET'])]
    public function index(Request $request, AttemptRepository $attempts, AttemptEventRepository $events, AttemptReview $review, SchoolClassRepository $classes, ReferentialCatalog $referential): Response
    {
        $teacher = $this->teacher();
        $classId = $request->query->getInt('classe') ?: null;
        $onlySignals = $request->query->getBoolean('indices');
        $list = $attempts->findSubmittedForTeacher($teacher, $classId);
        $journals = $events->findForAttempts($list);

        $rows = [];
        foreach ($list as $attempt) {
            $analysis = $review->analyze($attempt, $journals[(string) $attempt->getId()] ?? []);
            if ($onlySignals && !$analysis->hasAttention()) {
                continue;
            }
            $rows[] = ['attempt' => $attempt, 'analysis' => $analysis, 'item' => $referential->item($attempt->getItemCode())];
        }

        return $this->render('teacher/attempts/index.html.twig', [
            'rows' => $rows,
            'classes' => $classes->findForTeacher($teacher),
            'classId' => $classId,
            'onlySignals' => $onlySignals,
        ]);
    }

    #[Route('/enseignant/tentatives/{id}', name: 'teacher_attempt_show', methods: ['GET'])]
    #[IsGranted(AttemptVoter::REVIEW, subject: 'attempt', statusCode: 404)]
    public function show(#[MapEntity(id: 'id')] Attempt $attempt, AttemptEventRepository $events, AttemptReview $review, ReferentialCatalog $referential): Response
    {
        $journal = $events->findForAttempt($attempt);

        return $this->render('teacher/attempts/show.html.twig', [
            'attempt' => $attempt,
            'item' => $referential->item($attempt->getItemCode()),
            'questions' => $attempt->getSnapshot(),
            'analysis' => $review->analyze($attempt, $journal),
            'events' => $journal,
            'reconstructs' => $review->reconstructs($attempt),
        ]);
    }
}
