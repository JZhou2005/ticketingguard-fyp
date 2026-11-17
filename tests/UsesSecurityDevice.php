<?php

namespace Tests;

trait UsesSecurityDevice
{
    protected function useSecurityDevice(string $name): static
    {
        $this->withCookie('tg_device', hash('sha256', $name));
        return $this;
    }
}
