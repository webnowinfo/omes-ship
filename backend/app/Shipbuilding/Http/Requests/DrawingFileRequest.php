<?php

namespace App\Shipbuilding\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

/** The drawing file of a revision: PDF, image or CAD exchange format. */
class DrawingFileRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'file' => ['required', 'file', 'max:51200', 'extensions:pdf,png,jpg,jpeg,tif,tiff,dwg,dxf'],
        ];
    }
}
