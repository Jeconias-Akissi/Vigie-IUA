<?php
declare(strict_types=1);

final class FiltrageService
{
    private const MIN_DESCRIPTION_LENGTH = 15;
    private const MIN_WORD_COUNT = 3;
    private const MAX_REPORTS_PER_10_MIN = 5;

    private const CRITICAL_KEYWORDS = [
        'électrique',
        'electrique',
        'fissure',
        'fuite importante',
        'danger',
        'incendie',
        'étincelle',
        'etincelle',
        'court-circuit',
        'court circuit',
        'électrocution',
        'electrocution',
        'effondrement',
        'fumée',
        'fumee',
    ];

    public static function evaluer(
        string $typeProbleme,
        string $description,
        string $honeypot,
        int $formLoadedAt,
        string $ipHash
    ): array {
        if (trim($honeypot) !== '') {
            return self::verdict('quarantaine', 0, 'Soumission automatisée détectée.');
        }

        if ($formLoadedAt > 0 && (time() - $formLoadedAt) < 2) {
            return self::verdict(
                'invalide',
                20,
                'Envoi un peu rapide : prenez quelques secondes pour relire votre signalement.'
            );
        }

        if (!array_key_exists($typeProbleme, PROBLEM_TYPES)) {
            return self::verdict('invalide', 0, 'Veuillez choisir un type de problème dans la liste.');
        }

        $baseCircuit = (string) (PROBLEM_TYPES[$typeProbleme]['circuit'] ?? 'direction');
        $cleanDesc = trim(preg_replace('/\s+/u', ' ', $description) ?? '');
        $length = mb_strlen($cleanDesc, 'UTF-8');

        if ($length < self::MIN_DESCRIPTION_LENGTH) {
            return self::verdict(
                'invalide',
                25,
                'Merci de décrire le problème un peu plus en détail (au moins ' . self::MIN_DESCRIPTION_LENGTH . ' caractères).',
                $baseCircuit
            );
        }

        preg_match_all('/\p{L}{2,}/u', $cleanDesc, $wordMatches);
        $words = $wordMatches[0] ?? [];
        if (count($words) < self::MIN_WORD_COUNT) {
            return self::verdict(
                'invalide',
                30,
                'Merci de rédiger une phrase claire avec au moins ' . self::MIN_WORD_COUNT . ' mots.',
                $baseCircuit
            );
        }

        if ($ipHash !== '' && self::exceedsRateLimit($ipHash)) {
            return self::verdict(
                'quarantaine',
                15,
                'Trop de signalements envoyés en peu de temps depuis cette connexion.',
                $baseCircuit
            );
        }

        $score = 100;
        $raisons = [];

        if (preg_match('/(.)\1{4,}/u', $cleanDesc)) {
            $score -= 50;
            $raisons[] = 'répétition excessive de caractères';
        }

        if (preg_match('/(https?:\/\/|www\.|\.xyz|\.ru|\.tk)/i', $cleanDesc)) {
            $score -= 55;
            $raisons[] = 'présence de lien URL non autorisé';
        }

        $spamTokens = [
            'test', 'testing', 'azerty', 'qwerty', 'blabla', 'lorem', 'ipsum',
            'asdf', 'qsdf', 'wxcv', 'lol', 'mdr', 'ptdr', 'xd', 'haha', 'hehe',
            'rien', 'aucun', 'coucou', 'salut', 'bonjour', 'fake', 'spam',
        ];
        $lowerWords = array_map(function (string $w): string {
            return mb_strtolower($w, 'UTF-8');
        }, $words);
        $spamHits = 0;
        foreach ($lowerWords as $w) {
            if (in_array($w, $spamTokens, true)) {
                $spamHits++;
            }
        }
        if ($spamHits > 0 && ($spamHits / count($lowerWords)) >= 0.4) {
            $score -= 60;
            $raisons[] = 'contenu assimilé à un essai ou une plaisanterie';
        }

        preg_match_all('/\p{L}/u', $cleanDesc, $letterMatches);
        if ((count($letterMatches[0]) / max(1, $length)) < 0.45) {
            $score -= 45;
            $raisons[] = 'texte insuffisamment intelligible';
        }

        if (count($words) >= 4 && count(array_unique($lowerWords)) <= 2) {
            $score -= 50;
            $raisons[] = 'message répétitif sans information utile';
        }

        if (self::isRecentDuplicate($typeProbleme, $cleanDesc)) {
            $score -= 55;
            $raisons[] = 'signalement identique déjà enregistré récemment';
        }

        $score = max(0, min(100, $score));
        if ($score < 60) {
            return self::verdict(
                'quarantaine',
                $score,
                'Bloqué par le filtrage : ' . implode(', ', $raisons) . '.',
                $baseCircuit
            );
        }

        if ($baseCircuit === 'sg') {
            $keyword = self::detectCriticalKeyword($cleanDesc);
            if ($keyword !== null) {
                return self::verdict(
                    'accepte',
                    $score,
                    sprintf('Signalement promu vers la direction suite à la détection du mot-clé critique « %s ».', $keyword),
                    'direction',
                    true
                );
            }
        }

        return self::verdict('accepte', $score, 'Signalement sérieux et recevable.', $baseCircuit);
    }

    private static function verdict(
        string $decision,
        int $score,
        string $motif,
        string $circuit = 'direction',
        bool $promu = false
    ): array {
        return [
            'decision' => $decision,
            'score' => $score,
            'motif' => $motif,
            'circuit_effectif' => $circuit,
            'promu_direction' => $promu,
        ];
    }

    private static function detectCriticalKeyword(string $description): ?string
    {
        foreach (self::CRITICAL_KEYWORDS as $keyword) {
            if (mb_stripos($description, $keyword, 0, 'UTF-8') !== false) {
                return $keyword;
            }
        }
        return null;
    }

    private static function exceedsRateLimit(string $ipHash): bool
    {
        $pdo = Database::getConnection();
        $stmt = $pdo->prepare(
            'SELECT COUNT(*) FROM signalements
             WHERE ip_hash = :ip_hash
               AND created_at >= (NOW() - INTERVAL 10 MINUTE)'
        );
        $stmt->execute([':ip_hash' => $ipHash]);
        return (int) $stmt->fetchColumn() >= self::MAX_REPORTS_PER_10_MIN;
    }

    private static function isRecentDuplicate(string $typeProbleme, string $cleanDesc): bool
    {
        $pdo = Database::getConnection();
        $stmt = $pdo->prepare(
            'SELECT COUNT(*) FROM signalements
             WHERE type_probleme = :type
               AND LOWER(TRIM(description)) = LOWER(:desc)
               AND created_at >= (NOW() - INTERVAL 30 MINUTE)'
        );
        $stmt->execute([
            ':type' => $typeProbleme,
            ':desc' => $cleanDesc,
        ]);
        return (int) $stmt->fetchColumn() > 0;
    }
}
