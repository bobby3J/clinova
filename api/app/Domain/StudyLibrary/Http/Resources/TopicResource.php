<?php

namespace App\Domain\StudyLibrary\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin \App\Domain\StudyLibrary\Models\Topic
 */
class TopicResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            // Needed to group a bulk ?subject_id[]=... response back by
            // subject on the frontend — harmless for the single-subject_id
            // case, where the caller already knows it from the query param.
            'subject_id' => $this->subject_id,
            'name' => $this->name,
            'slug' => $this->slug,
            'order' => $this->order,
            'study_materials' => StudyMaterialResource::collection($this->whenLoaded('studyMaterials')),
        ];
    }
}
