<?php

namespace App\Support\GitHub;

/**
 * Reads the dependencies a Dependabot pull request moves, from its title and
 * body: "Bump vendor/package from 1.2.3 to 1.2.4", "Bumps [vendor/package](…)
 * from 1.2.3 to 1.2.4.", "Updates `vendor/package` from 1.2.3 to 1.2.4" in a
 * group. Anything it cannot read for sure makes it give up (null): the pull
 * request is then left alone.
 */
final class DependabotUpdates
{
    /**
     * A workflow of the devkit is named with its path:
     * david-grosskost/suitecrm-devkit/.github/workflows/checks.yml.
     */
    private const string UPDATE = '~\b(?:bumps?|updates?)\s+\[?`?(?<package>[\w.\-]+/[\w.\-]+(?:/[\w.\-/]+)?)`?\]?(?:\([^)\s]*\))?\s+from\s+`?(?<from>[\w.\-+]+?)`?\s+to\s+`?(?<to>[\w.\-+]+?)`?(?=[\s,;:)]|\.(?:\s|$)|$)~i';

    /** "Updates `vendor/package` to 1.2.4": no version to start from. */
    private const string UPDATE_WITHOUT_FROM = '~\b(?:bumps?|updates?)\s+\[?`?[\w.\-]+/[\w.\-/]+`?\]?(?:\([^)\s]*\))?\s+to\b~i';

    private const string GROUP_COUNT = '~\bwith\s+(?<count>\d+)\s+updates?\b~i';

    /**
     * @return list<DependencyUpdate>|null null when the versions cannot be read for sure
     */
    public static function parse(string $title, string $body): ?array
    {
        // Release notes, changelog and commits come folded in <details>: they
        // quote other bumps, which are not this pull request's.
        $body = preg_replace('~<details\b.*?</details>~is', '', $body) ?? '';
        $text = $title."\n".$body;

        // A change of constraint in composer.json, not of version.
        if (preg_match('~\brequirements?\s+on\b~i', $text) === 1 || preg_match(self::UPDATE_WITHOUT_FROM, $text) === 1) {
            return null;
        }

        preg_match_all(self::UPDATE, $text, $matches, PREG_SET_ORDER);

        /** @var array<string, DependencyUpdate> $updates */
        $updates = [];

        foreach ($matches as $match) {
            $update = new DependencyUpdate($match['package'], $match['from'], $match['to']);
            $known = $updates[$update->package] ?? null;

            // The same package read with two different versions: in doubt.
            if ($known !== null && ($known->from !== $update->from || $known->to !== $update->to)) {
                return null;
            }

            $updates[$update->package] = $update;
        }

        if ($updates === []) {
            return null;
        }

        // A group announces how many dependencies it moves: all must be read
        // (a lock file moved across ecosystems may add one more, read too).
        if (preg_match(self::GROUP_COUNT, $text, $group) === 1 && count($updates) < (int) $group['count']) {
            return null;
        }

        return array_values($updates);
    }
}
