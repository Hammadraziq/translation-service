<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\StoreTranslationRequest;
use App\Http\Requests\UpdateTranslationRequest;
use App\Services\TranslationService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use OpenApi\Attributes as OA;

class TranslationController extends Controller
{
    public function __construct(
        private readonly TranslationService $service,
    ) {}

    #[OA\Post(
        path: '/api/translations',
        tags: ['Translations'],
        summary: 'Create a new translation',
        security: [['sanctum' => []]],
        requestBody: new OA\RequestBody(
            required: true,
            content: new OA\JsonContent(
                required: ['key', 'values'],
                properties: [
                    new OA\Property(property: 'key', type: 'string', example: 'welcome.title'),
                    new OA\Property(
                        property: 'tags',
                        type: 'array',
                        items: new OA\Items(type: 'string'),
                        example: ['mobile', 'web'],
                    ),
                    new OA\Property(
                        property: 'values',
                        type: 'array',
                        items: new OA\Items(
                            properties: [
                                new OA\Property(property: 'locale', type: 'string', example: 'en'),
                                new OA\Property(property: 'value', type: 'string', example: 'Welcome'),
                            ],
                            type: 'object',
                        ),
                    ),
                ],
            ),
        ),
        responses: [
            new OA\Response(response: 201, description: 'Translation created'),
            new OA\Response(response: 401, description: 'Unauthenticated'),
            new OA\Response(response: 422, description: 'Validation error'),
        ],
    )]
    public function store(StoreTranslationRequest $request): JsonResponse
    {
        $translation = $this->service->create($request->validated());

        return response()->json($translation, 201);
    }

    #[OA\Put(
        path: '/api/translations/{id}',
        tags: ['Translations'],
        summary: 'Update a translation',
        security: [['sanctum' => []]],
        parameters: [
            new OA\Parameter(name: 'id', in: 'path', required: true, schema: new OA\Schema(type: 'integer')),
        ],
        requestBody: new OA\RequestBody(
            required: true,
            content: new OA\JsonContent(
                required: ['key', 'values'],
                properties: [
                    new OA\Property(property: 'key', type: 'string', example: 'welcome.title'),
                    new OA\Property(
                        property: 'tags',
                        type: 'array',
                        items: new OA\Items(type: 'string'),
                    ),
                    new OA\Property(
                        property: 'values',
                        type: 'array',
                        items: new OA\Items(
                            properties: [
                                new OA\Property(property: 'locale', type: 'string'),
                                new OA\Property(property: 'value', type: 'string'),
                            ],
                            type: 'object',
                        ),
                    ),
                ],
            ),
        ),
        responses: [
            new OA\Response(response: 200, description: 'Translation updated'),
            new OA\Response(response: 401, description: 'Unauthenticated'),
            new OA\Response(response: 404, description: 'Not found'),
            new OA\Response(response: 422, description: 'Validation error'),
        ],
    )]
    public function update(UpdateTranslationRequest $request, int $translation): JsonResponse
    {
        $updated = $this->service->update($translation, $request->validated());

        return response()->json($updated);
    }

    #[OA\Get(
        path: '/api/translations',
        tags: ['Translations'],
        summary: 'List translations (paginated)',
        security: [['sanctum' => []]],
        parameters: [
            new OA\Parameter(name: 'page', in: 'query', schema: new OA\Schema(type: 'integer')),
        ],
        responses: [
            new OA\Response(
                response: 200,
                description: 'Paginated translation list',
                content: new OA\JsonContent(
                    properties: [
                        new OA\Property(property: 'data', type: 'array', items: new OA\Items(type: 'object')),
                        new OA\Property(
                            property: 'meta',
                            type: 'object',
                            properties: [
                                new OA\Property(property: 'current_page', type: 'integer'),
                                new OA\Property(property: 'last_page', type: 'integer'),
                                new OA\Property(property: 'total', type: 'integer'),
                            ],
                        ),
                    ],
                ),
            ),
            new OA\Response(response: 401, description: 'Unauthenticated'),
        ],
    )]
    public function index(Request $request): JsonResponse
    {
        $paginator = $this->service->list();

        return response()->json([
            'data' => $paginator->items(),
            'meta' => [
                'current_page' => $paginator->currentPage(),
                'last_page'    => $paginator->lastPage(),
                'total'        => $paginator->total(),
            ],
        ]);
    }

    #[OA\Get(
        path: '/api/translations/search',
        tags: ['Translations'],
        summary: 'Search translations',
        security: [['sanctum' => []]],
        parameters: [
            new OA\Parameter(name: 'key', in: 'query', schema: new OA\Schema(type: 'string')),
            new OA\Parameter(name: 'tag', in: 'query', schema: new OA\Schema(type: 'string')),
            new OA\Parameter(name: 'content', in: 'query', schema: new OA\Schema(type: 'string')),
        ],
        responses: [
            new OA\Response(response: 200, description: 'Matching translations'),
            new OA\Response(response: 401, description: 'Unauthenticated'),
        ],
    )]
    public function search(Request $request): JsonResponse
    {
        $results = $this->service->search(
            key: $request->query('key'),
            tag: $request->query('tag'),
            content: $request->query('content'),
        );

        return response()->json(['data' => $results]);
    }

    #[OA\Get(
        path: '/api/export',
        tags: ['Translations'],
        summary: 'Export all translations as locale map',
        security: [['sanctum' => []]],
        responses: [
            new OA\Response(
                response: 200,
                description: 'Locale-keyed translation map',
                content: new OA\JsonContent(
                    example: ['en' => ['welcome.title' => 'Welcome'], 'fr' => ['welcome.title' => 'Bienvenue']],
                ),
            ),
            new OA\Response(response: 401, description: 'Unauthenticated'),
        ],
    )]
    public function export(): JsonResponse
    {
        return response()->json($this->service->export());
    }
}
