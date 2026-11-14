<?php

declare(strict_types=1);

namespace App\Tests\Functional;

use App\Quiz\Entity\Attempt;
use App\Quiz\Repository\AttemptEventRepository;
use App\Quiz\Repository\QuestionRepository;
use App\Quiz\Service\AttemptComposer;
use App\Quiz\Service\QuizRunner;
use App\Referential\Service\ReferentialCatalog;

final class QuizJournalTest extends AppTestCase
{
    /** Graine dont le tirage contient la question paramétrée prem-bin-p1. */
    private function seedDrawing(string $questionCode, string $item): int
    {
        $composer = static::getContainer()->get(AttemptComposer::class);
        $pool = static::getContainer()->get(QuestionRepository::class)->findActiveForItem($item);
        for ($seed = 1; $seed < 500; ++$seed) {
            if (\in_array($questionCode, array_column($composer->compose($seed, $pool, 3)['questions'], 'code'), true)) {
                return $seed;
            }
        }
        self::fail('Aucune graine ne tire '.$questionCode);
    }

    private function startAttempt(int $seed): Attempt
    {
        $item = static::getContainer()->get(ReferentialCatalog::class)->item('prem-ent-binaire');
        self::assertNotNull($item);

        return static::getContainer()->get(QuizRunner::class)->start($this->user('ada.l'), $item, '10.0.0.1', 'Navigateur-A', $seed);
    }

    public function testParameterizedQuestionJournalAndTeacherReview(): void
    {
        $attempt = $this->startAttempt($this->seedDrawing('prem-bin-p1', 'prem-ent-binaire'));
        $id = (string) $attempt->getId();
        $index = array_search('prem-bin-p1', array_column($attempt->getSnapshot(), 'code'), true);
        self::assertIsInt($index);
        $params = $attempt->getSnapshot()[$index]['params'] ?? [];
        $binary = (string) $params['b'];
        self::assertSame(decbin((int) $params['n']), $binary);

        $this->loginStudent('ada.l');
        $crawler = $this->client->request('GET', "/tentative/$id/question/".($index + 1), [], [], ['REMOTE_ADDR' => '10.0.0.1', 'HTTP_USER_AGENT' => 'Navigateur-A']);
        self::assertResponseIsSuccessful();
        $html = (string) $this->client->getResponse()->getContent();
        self::assertStringContainsString('Écris '.$params['n'].' en base 2', $html);
        self::assertStringNotContainsString($binary, $html, 'La réponse attendue ne doit jamais arriver dans le navigateur.');
        self::assertSelectorExists('.quiz-statement');
        self::assertSelectorExists('#reponse[data-action="paste->quiz#pasted"]');

        // Journal envoyé par le navigateur : types inconnus et détails non numériques ignorés.
        $token = (string) $crawler->filter('[data-quiz-token-value]')->attr('data-quiz-token-value');
        $this->client->request('POST', "/tentative/$id/journal", [], [], ['CONTENT_TYPE' => 'application/json', 'REMOTE_ADDR' => '10.0.0.1', 'HTTP_USER_AGENT' => 'Navigateur-A'], json_encode([
            'token' => $token,
            'events' => [
                ['type' => 'focus_perdu', 'question' => $index, 'at' => (int) (microtime(true) * 1000)],
                ['type' => 'focus_retrouve', 'question' => $index, 'duree_ms' => 45000],
                ['type' => 'collage', 'question' => $index, 'longueur' => 8],
                ['type' => 'affichage', 'question' => 0],
                ['type' => 'triche', 'question' => 0],
                'pas un objet',
            ],
        ], \JSON_THROW_ON_ERROR));
        self::assertResponseIsSuccessful();
        self::assertSame(['retenus' => 3], json_decode((string) $this->client->getResponse()->getContent(), true));

        $this->client->request('POST', "/tentative/$id/journal", [], [], ['CONTENT_TYPE' => 'application/json'], '{"token":"faux","events":[]}');
        self::assertResponseStatusCodeSame(403);

        // Réponse depuis une autre adresse IP et un autre navigateur : les deux changements sont journalisés.
        $form = $crawler->filter('form')->first()->form();
        $values = $form->getPhpValues();
        $values['reponse'] = $binary;
        $values['aller'] = 'recapitulatif';
        $this->client->request('POST', $form->getUri(), $values, [], ['REMOTE_ADDR' => '10.9.9.9', 'HTTP_USER_AGENT' => 'Navigateur-B']);
        self::assertResponseRedirects("/tentative/$id/recapitulatif");

        $crawler = $this->client->request('GET', "/tentative/$id/recapitulatif", [], [], ['REMOTE_ADDR' => '10.9.9.9', 'HTTP_USER_AGENT' => 'Navigateur-B']);
        $this->client->submit($crawler->filter('form[data-quiz-final]')->form(), [], ['REMOTE_ADDR' => '10.9.9.9', 'HTTP_USER_AGENT' => 'Navigateur-B']);
        self::assertResponseRedirects("/tentative/$id/resultat");

        // Après l'envoi, le navigateur ne peut plus rien ajouter au journal.
        $this->client->request('POST', "/tentative/$id/journal", [], [], ['CONTENT_TYPE' => 'application/json'], json_encode(['token' => $token, 'events' => [['type' => 'collage']]], \JSON_THROW_ON_ERROR));
        self::assertResponseStatusCodeSame(204);

        $events = static::getContainer()->get(AttemptEventRepository::class)->findBy(['attempt' => $attempt->getId()]);
        $types = array_map(static fn ($e) => $e->getType(), $events);
        foreach (['debut', 'affichage', 'reponse', 'envoi', 'focus_perdu', 'collage', 'changement_ip', 'changement_navigateur'] as $expected) {
            self::assertContains($expected, $types);
        }
        self::assertSame(1, \count(array_filter($types, static fn ($t) => 'collage' === $t)));

        // Vue enseignant : ce que l'élève a vu, les valeurs tirées, la graine et les indices.
        $this->client->loginUser($this->user('prof'), 'teacher');
        $this->client->request('GET', "/enseignant/tentatives/$id");
        self::assertResponseIsSuccessful();
        $page = (string) $this->client->getResponse()->getContent();
        self::assertStringContainsString('n = '.$params['n'], $page);
        self::assertStringContainsString((string) $attempt->getSeed(), $page);
        self::assertStringContainsString('identique à partir de la graine', $page);
        self::assertStringContainsString('Texte collé dans une réponse', $page);
        self::assertStringContainsString('Adresse IP changée en cours de test', $page);
        self::assertStringContainsString('Navigateur changé en cours de test', $page);

        $this->client->request('GET', '/enseignant/tentatives?indices=1');
        self::assertSelectorTextContains('table', 'Ada L.');

        $this->client->request('GET', '/enseignant/eleves/'.$this->user('ada.l')->getId());
        self::assertSelectorExists('a[href="/enseignant/tentatives/'.$id.'"]');
    }

    public function testParameterizedValuesDifferBetweenStudentsAndAnotherStudentsAnswerIsWrong(): void
    {
        $composer = static::getContainer()->get(AttemptComposer::class);
        $pool = static::getContainer()->get(QuestionRepository::class)->findActiveForItem('prem-ent-binaire');
        $values = [];
        for ($seed = 1; $seed <= 300; ++$seed) {
            foreach ($composer->compose($seed, $pool, 3)['questions'] as $q) {
                if ('prem-bin-p1' === $q['code']) {
                    $values[(int) ($q['params']['n'] ?? 0)] = true;
                }
            }
        }
        self::assertGreaterThan(30, \count($values), 'Chaque élève reçoit en général un nombre différent.');

        $attempt = $this->startAttempt($this->seedDrawing('prem-bin-p1', 'prem-ent-binaire'));
        $index = (int) array_search('prem-bin-p1', array_column($attempt->getSnapshot(), 'code'), true);
        $n = (int) ($attempt->getSnapshot()[$index]['params']['n'] ?? 0);
        // Réponse juste pour un autre élève (un autre nombre) : fausse ici.
        static::getContainer()->get(QuizRunner::class)->answer($attempt, $index, decbin(200 === $n ? 201 : 200));
        $attempt->submit(new \DateTimeImmutable());

        self::assertFalse($attempt->getResults()[$index]);
    }
}
