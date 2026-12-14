<?php

namespace App\Services;

use App\Models\Template;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

class AdminTemplateStudioService
{
    /**
     * Filter the admin template catalog using status, tier, category, and search terms.
     *
     * @return Collection<int, Template>
     */
    public function getFilteredTemplates(string $status, string $tier, string $categoryFilter, string $search): Collection
    {
        $query = Template::with('category')->ordered();

        if ($status === 'active') {
            $query->where('is_active', true);
        } elseif ($status === 'inactive') {
            $query->where('is_active', false);
        }

        if ($tier === 'free') {
            $query->where('is_premium', false);
        } elseif ($tier === 'premium') {
            $query->where('is_premium', true);
        }

        if ($categoryFilter !== 'all') {
            $query->where('category_id', (int) $categoryFilter);
        }

        if (trim($search) !== '') {
            $term = '%'.trim($search).'%';
            $query->where(function ($subQuery) use ($term): void {
                $subQuery->where('name', 'like', $term)
                    ->orWhere('slug', 'like', $term)
                    ->orWhere('template_key', 'like', $term)
                    ->orWhere('blade_path', 'like', $term);
            });
        }

        return $query->get();
    }

    /**
     * Gather catalog KPI counters for filter badges.
     *
     * @return array{total: int, active: int, premium: int}
     */
    public function getCatalogCounts(): array
    {
        return [
            'total' => Template::count(),
            'active' => Template::where('is_active', true)->count(),
            'premium' => Template::where('is_premium', true)->count(),
        ];
    }

    /**
     * Normalize slug and template_key into lowercase dash/underscore identifiers with name fallbacks.
     *
     * @return array{slug: string, template_key: string}
     */
    public function normalizeIdentifiers(string $name, string $slug, string $templateKey): array
    {
        return [
            'slug' => Str::slug($slug !== '' ? $slug : $name),
            'template_key' => trim($templateKey) !== ''
                ? Str::lower((string) preg_replace('/\s+/', '-', trim($templateKey)))
                : Str::slug($name),
        ];
    }

    /**
     * Build Laravel validation rules for creating or updating a template.
     *
     * @param  array<int, string>  $layoutKeys
     * @return array<string, array<int, mixed>>
     */
    public function validationRules(?int $editingId, array $layoutKeys): array
    {
        return [
            'name' => ['required', 'string', 'max:120'],
            'slug' => [
                'required',
                'string',
                'max:140',
                'regex:/^[a-z0-9]+(?:-[a-z0-9]+)*$/',
                Rule::unique('templates', 'slug')->ignore($editingId),
            ],
            'template_key' => [
                'required',
                'string',
                'max:140',
                'regex:/^[a-z0-9]+(?:[-_][a-z0-9]+)*$/',
                Rule::unique('templates', 'template_key')->ignore($editingId),
            ],
            'category_id' => ['required', 'integer', 'exists:categories,id'],
            'blade_path' => ['required', 'string', Rule::in($layoutKeys)],
            'is_premium' => ['boolean'],
            'is_active' => ['boolean'],
            'thumbnailUpload' => ['nullable', 'image', 'mimes:png,jpg,jpeg,webp', 'max:5120'],
        ];
    }

    /**
     * Provide Indonesian validation error messages for template studio forms.
     *
     * @return array<string, string>
     */
    public function validationMessages(): array
    {
        return [
            'name.required' => 'Nama template wajib diisi.',
            'slug.required' => 'Slug template wajib diisi.',
            'slug.regex' => 'Slug hanya boleh berisi huruf kecil, angka, dan tanda hubung (-).',
            'slug.unique' => 'Slug template sudah digunakan.',
            'template_key.required' => 'Template key wajib diisi.',
            'template_key.regex' => 'Template key hanya boleh berisi huruf kecil, angka, tanda hubung (-), atau garis bawah (_).',
            'template_key.unique' => 'Template key sudah digunakan.',
            'category_id.required' => 'Kategori template wajib dipilih.',
            'category_id.exists' => 'Kategori yang dipilih tidak ditemukan.',
            'blade_path.in' => 'Layout Blade yang dipilih tidak terdaftar atau tidak tersedia.',
            'thumbnailUpload.image' => 'File thumbnail harus berupa gambar yang valid.',
            'thumbnailUpload.mimes' => 'Format thumbnail yang didukung adalah PNG, JPG, JPEG, atau WebP.',
            'thumbnailUpload.max' => 'Ukuran file thumbnail maksimal 5 MB.',
        ];
    }

    /**
     * Persist a newly created or edited template alongside thumbnail cleanup.
     *
     * @param  array<string, mixed>  $validated
     * @param  array<string, string>  $validatedTheme
     * @return array{template: Template, message: string}
     */
    public function saveTemplate(
        ?Template $existing,
        array $validated,
        array $validatedTheme,
        ?UploadedFile $thumbnailUpload,
        ?string $existingThumbnail,
    ): array {
        $payload = [
            'category_id' => (int) $validated['category_id'],
            'name' => trim((string) $validated['name']),
            'slug' => $validated['slug'],
            'template_key' => $validated['template_key'],
            'thumbnail_path' => $this->resolveThumbnailPath($existing, $thumbnailUpload, $existingThumbnail),
            'blade_path' => $validated['blade_path'],
            'is_premium' => (bool) $validated['is_premium'],
            'is_active' => (bool) $validated['is_active'],
            'theme_config' => $validatedTheme,
        ];

        if ($existing) {
            $existing->update($payload);

            return [
                'template' => $existing,
                'message' => "Template \"{$existing->name}\" berhasil diperbarui.",
            ];
        }

        $created = Template::create($payload);

        return [
            'template' => $created,
            'message' => "Template \"{$created->name}\" berhasil ditambahkan dengan konfigurasi tema terkunci.",
        ];
    }

    /**
     * Toggle template activation status and return feedback message.
     */
    public function toggleStatus(Template $template): string
    {
        $template->update(['is_active' => ! $template->is_active]);

        return $template->is_active
            ? "Template \"{$template->name}\" diaktifkan."
            : "Template \"{$template->name}\" dinonaktifkan.";
    }

    /**
     * Delete an unused template and its thumbnail, or reject when linked to invitations.
     *
     * @return array{deleted: bool, message: string}
     */
    public function deleteTemplate(Template $template): array
    {
        if ($template->invitationsCount() > 0) {
            return [
                'deleted' => false,
                'message' => "Template \"{$template->name}\" tidak dapat dihapus karena sedang digunakan pada undangan user.",
            ];
        }

        if ($template->thumbnail_path) {
            Storage::disk('public')->delete($template->thumbnail_path);
        }

        $deletedName = $template->name;
        $template->delete();

        return [
            'deleted' => true,
            'message' => "Template \"{$deletedName}\" berhasil dihapus.",
        ];
    }

    /**
     * Handle storing a newly uploaded thumbnail or deleting orphaned files.
     */
    private function resolveThumbnailPath(
        ?Template $existingTemplate,
        ?UploadedFile $thumbnailUpload,
        ?string $existingThumbnail,
    ): ?string {
        if ($thumbnailUpload) {
            if ($existingTemplate?->thumbnail_path) {
                Storage::disk('public')->delete($existingTemplate->thumbnail_path);
            }

            return $thumbnailUpload->store('templates/thumbnails', 'public');
        }

        if ($existingThumbnail) {
            return $existingThumbnail;
        }

        if ($existingTemplate?->thumbnail_path) {
            Storage::disk('public')->delete($existingTemplate->thumbnail_path);
        }

        return null;
    }
}
