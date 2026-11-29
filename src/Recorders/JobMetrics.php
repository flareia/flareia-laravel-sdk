<?php

namespace FlareIA\Sdk\Laravel\Recorders;

/**
 * While a queue job is running, traces carry only the job metrics.
 * Query text and bindings stay out of the payload.
 */
class JobMetrics
{
    private int $depth = 0;

    public function begin(): void
    {
        $this->depth++;
    }

    public function end(): void
    {
        $this->depth = max(0, $this->depth - 1);
    }

    public function only(): bool
    {
        return $this->depth > 0;
    }
}
