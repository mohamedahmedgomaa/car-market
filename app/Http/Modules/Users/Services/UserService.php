<?php

namespace App\Http\Modules\Users\Services;

use App\Http\Modules\Users\Models\User;
use App\Http\Modules\Users\Requests\LoginUserRequest;
use App\Http\Modules\Users\Requests\RegisterUserRequest;
use App\Http\Modules\Users\Requests\ShowUserRequest;
use Gomaa\Base\Base\Services\BaseApiService;
use App\Http\Modules\Users\Repositories\UserRepository;
use App\Http\Modules\Users\Mappers\UserMapper;
use App\Http\Modules\Users\Dtos\UserDto;
use Gomaa\Base\Base\Requests\BaseRequest;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Hash;

class UserService extends BaseApiService
{
    protected string $dtoClass = UserDto::class;
    protected string $mapperClass = UserMapper::class;

    /**
     * @param UserRepository $repository
     */
    public function __construct(UserRepository $repository)
    {
        parent::__construct($repository);
    }

    public function index(BaseRequest $request): JsonResponse
    {
        return $this->isAdmin() ? parent::index($request) : $this->forbidden();
    }

    public function show(BaseRequest $request, int $id): JsonResponse
    {
        return $this->canAccess($id) ? parent::show($request, $id) : $this->forbidden();
    }

    public function store(BaseRequest $request): JsonResponse
    {
        return $this->isAdmin() ? parent::store($request) : $this->forbidden();
    }

    public function update(BaseRequest $request, int $id, bool $restore = false): JsonResponse
    {
        if (!$this->canAccess($id)) {
            return $this->forbidden();
        }

        $data = $request->validated();

        if (!$this->isAdmin()) {
            unset($data['is_active']);
        }

        return $this->execute(function () use ($id, $data) {
            $user = $this->dbTransaction(fn () => $this->repository->updateById($id, $data));

            return $user
                ? $this->responseWithData($this->toDto($user))
                : $this->responseErrorThereIsNoData();
        });
    }

    public function destroy(BaseRequest $request, int $id): JsonResponse
    {
        return $this->canAccess($id) ? parent::destroy($request, $id) : $this->forbidden();
    }

    private function isAdmin(): bool
    {
        return auth('api_admin')->check();
    }

    private function canAccess(int $id): bool
    {
        return $this->isAdmin() || (int) auth('api')->id() === $id;
    }

    private function forbidden(): JsonResponse
    {
        return $this->responseWithError('Forbidden: You can only access your own account.', 403);
    }

    public function register(RegisterUserRequest $request)
    {
        $user = $this->repository->save($request->only(['name', 'email', 'phone', 'password']));

        $token = $user->createToken('Api Token')->accessToken;

        return $this->responseWithData([
            'user'=> $this->toDto($user),
            'token'=> $token,
        ], 201);
    }

    public function login(LoginUserRequest $request) {
        $user = User::where('email', $request->email)->first();

        if ($user && Hash::check($request->password, $user->password)) {
            if (!$user->is_active) {
                return $this->responseWithError('Your account is currently deactivated. Please contact support.', 403);
            }

            $token = $user->createToken('Api Token')->accessToken;

            return $this->responseWithData([
                'user'=> $this->toDto($user),
                'token'=> $token,
            ], 200);
        }

        return $this->responseWithError('Unauthorized', 401);
    }


    public function logout(ShowUserRequest $request)
    {
        $request->user()->token()->revoke();
        return $this->responseWithMessage('Logged out successfully', 200);
    }

    public function me(ShowUserRequest $request)
    {
        return $this->responseWithData($this->toDto($request->user()), 200);
    }
}
