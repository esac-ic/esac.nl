<?php

namespace App\CustomClasses\Eboekhouden;

/** What a sync of a member did, or in a dry run would do. */
final class SyncResult
{
    /**
     * @param ?string $action create, link, update or unchanged; null when the sync failed
     * @param ?array $relation the relation found in e-Boekhouden, null when it is (or would be) created
     * @param ?string $error why the sync failed, null when it succeeded
     * @param bool $reactivated whether the relation the treasurer deactivated is (or would be) made active again,
     *     because the member returned
     */
    public function __construct(
        public readonly ?string $action,
        public readonly ?array $relation = null,
        public readonly ?string $error = null,
        public readonly bool $reactivated = false,
    ) {
    }

    public function withReactivated(): self
    {
        return new self($this->action, $this->relation, $this->error, true);
    }

    public static function failed(string $error): self
    {
        return new self(null, error: $error);
    }

    public function succeeded(): bool
    {
        return $this->error === null;
    }
}
