<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class StudentProfileResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'student_no' => $this->student_no,
            'school' => $this->school,
            'course' => $this->course,
            'company' => $this->company,
            'supervisor_name' => $this->supervisor_name,
            'contact_number' => $this->contact_number,
        ];
    }
}
