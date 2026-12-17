<?php

namespace App\Http\Integrations\GitHub\Data;

/**
 * An open pull request. mergeableState comes only with the pull request's own
 * page (GetPullRequest): GitHub computes it on demand.
 */
final readonly class PullRequest
{
    public function __construct(
        public int $number,
        public string $title,
        public string $body,
        public string $author,
        public string $headSha,
        public string $htmlUrl,
        public ?string $mergeableState = null,
        /** The branch it comes from (release-please--…, chore/init). */
        public string $headRef = '',
    ) {}

    /**
     * @param  array<array-key, mixed>  $data  GitHub's pull request object
     */
    public static function fromGitHub(array $data): self
    {
        $string = function (mixed $value): string {
            return is_string($value) ? $value : '';
        };
        $user = is_array($data['user'] ?? null) ? $data['user'] : [];
        $head = is_array($data['head'] ?? null) ? $data['head'] : [];

        return new self(
            number: is_int($data['number'] ?? null) ? $data['number'] : 0,
            title: $string($data['title'] ?? null),
            body: $string($data['body'] ?? null),
            author: $string($user['login'] ?? null),
            headSha: $string($head['sha'] ?? null),
            htmlUrl: $string($data['html_url'] ?? null),
            mergeableState: is_string($data['mergeable_state'] ?? null) ? $data['mergeable_state'] : null,
            headRef: $string($head['ref'] ?? null),
        );
    }
}
