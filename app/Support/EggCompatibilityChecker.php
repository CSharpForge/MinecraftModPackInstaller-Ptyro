<?php

namespace Pterodactyl\BlueprintFramework\Extensions\modpackinstaller\Support;

/**
 * Best-effort comparison of a modpack's required mod loader against a
 * server's egg. Community egg naming isn't standardized (see CLAUDE.md's
 * "Unverified assumptions" section), so this only ever produces a
 * warn-or-inform verdict - callers must never turn 'mismatch' into a hard
 * block, only a warning the user can acknowledge and override.
 *
 * Framework-free by design so it can be unit tested without booting
 * Pterodactyl/Laravel, matching ModpackManifest/ModFileSetDiffer.
 */
class EggCompatibilityChecker
{
    public const RESULT_MATCH = 'match';
    public const RESULT_MISMATCH = 'mismatch';
    public const RESULT_UNKNOWN = 'unknown';

    private const KNOWN_LOADERS = ['forge', 'neoforge', 'fabric', 'quilt'];

    /**
     * @return array{result: string, matched_on: string[], reasons: string[]}
     */
    public static function check(
        ?string $modLoader,
        ?string $minecraftVersion,
        ?string $eggName,
        ?string $dockerImage,
        ?string $startupCommand,
    ): array {
        $loaderName = self::extractLoaderName($modLoader);

        if ($loaderName === null) {
            return [
                'result' => self::RESULT_UNKNOWN,
                'matched_on' => [],
                'reasons' => ['This modpack does not declare a mod loader.'],
            ];
        }

        $haystacks = [
            'egg name' => $eggName,
            'docker image' => $dockerImage,
            'startup command' => $startupCommand,
        ];

        $matchedOn = [];
        $conflicts = [];

        foreach ($haystacks as $label => $value) {
            if ($value === null || $value === '') {
                continue;
            }

            $lower = strtolower($value);

            foreach (self::KNOWN_LOADERS as $loader) {
                if (!str_contains($lower, $loader)) {
                    continue;
                }

                if ($loader === $loaderName) {
                    $matchedOn[] = $label;
                } else {
                    $conflicts[] = sprintf('%s (looks like %s)', $label, $loader);
                }
            }

            if (str_contains($lower, 'vanilla')) {
                $conflicts[] = $label . ' (looks like vanilla)';
            }
        }

        $reasons = [];

        if (!empty($matchedOn)) {
            $reasons[] = sprintf('Found "%s" in: %s.', $loaderName, implode(', ', array_unique($matchedOn)));
        }

        if (!empty($conflicts)) {
            $reasons[] = sprintf('Found a different loader in: %s.', implode(', ', array_unique($conflicts)));
        }

        if ($minecraftVersion) {
            $foundVersion = false;
            foreach ($haystacks as $value) {
                if ($value !== null && str_contains($value, $minecraftVersion)) {
                    $foundVersion = true;
                    break;
                }
            }

            if (!$foundVersion) {
                $reasons[] = sprintf('Could not confirm Minecraft %s anywhere in the server\'s egg/image/startup command.', $minecraftVersion);
            }
        }

        if (!empty($conflicts)) {
            $result = self::RESULT_MISMATCH;
        } elseif (!empty($matchedOn)) {
            $result = self::RESULT_MATCH;
        } else {
            $result = self::RESULT_UNKNOWN;
            $reasons[] = 'Could not find a recognizable mod loader in the server\'s egg name, image, or startup command.';
        }

        return [
            'result' => $result,
            'matched_on' => array_values(array_unique($matchedOn)),
            'reasons' => $reasons,
        ];
    }

    private static function extractLoaderName(?string $modLoader): ?string
    {
        if (!$modLoader) {
            return null;
        }

        $name = strtolower(strtok($modLoader, '-'));

        return in_array($name, self::KNOWN_LOADERS, true) ? $name : null;
    }
}
