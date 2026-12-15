<?php

namespace App\Http\Requests;

class UpdateCrmLossReasonRequest extends StoreCrmLossReasonRequest
{
    protected function ignoreId(): ?int
    {
        return (int) $this->route('id');
    }
}
