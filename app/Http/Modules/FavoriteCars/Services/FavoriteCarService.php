<?php

namespace App\Http\Modules\FavoriteCars\Services;

use Gomaa\Base\Base\Services\BaseApiService;
use App\Http\Modules\FavoriteCars\Repositories\FavoriteCarRepository;
use App\Http\Modules\FavoriteCars\Mappers\FavoriteCarMapper;
use App\Http\Modules\FavoriteCars\Dtos\FavoriteCarDto;
use App\Http\Modules\FavoriteCars\Models\FavoriteCar;
use Gomaa\Base\Base\Requests\BaseRequest;
use Illuminate\Http\JsonResponse;

class FavoriteCarService extends BaseApiService
{
    protected string $dtoClass = FavoriteCarDto::class;
    protected string $mapperClass = FavoriteCarMapper::class;

    /**
     * @param FavoriteCarRepository $repository
     */
    public function __construct(FavoriteCarRepository $repository)
    {
        parent::__construct($repository);
    }

    public function index(BaseRequest $request): JsonResponse
    {
        // The query builder reads its filters from the current request
        request()->query->set('filter', [
            ...(array) $request->query('filter', []),
            'user_id' => auth('api')->id(),
        ]);

        return parent::index($request);
    }

    public function show(BaseRequest $request, int $id): JsonResponse
    {
        return $this->owns($id) ? parent::show($request, $id) : $this->responseErrorThereIsNoData();
    }

    public function store(BaseRequest $request): JsonResponse
    {
        return $this->execute(function () use ($request) {
            $favorite = FavoriteCar::firstOrCreate([
                'user_id' => auth('api')->id(),
                'car_id' => $request->validated('car_id'),
            ]);

            return $this->responseWithData($this->toDto($favorite));
        });
    }

    public function update(BaseRequest $request, int $id, bool $restore = false): JsonResponse
    {
        return $this->responseWithError('Forbidden', 403);
    }

    public function destroy(BaseRequest $request, int $id): JsonResponse
    {
        return $this->owns($id) ? parent::destroy($request, $id) : $this->responseErrorThereIsNoData();
    }

    private function owns(int $id): bool
    {
        return FavoriteCar::whereKey($id)->where('user_id', auth('api')->id())->exists();
    }
}
