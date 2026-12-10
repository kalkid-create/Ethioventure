<?php
class AuthController {
    public function register(): void { json_response(['message' => 'Registration endpoint ready']); }
    public function login(): void { json_response(['message' => 'Login endpoint ready']); }
    public function logout(): void { json_response(['message' => 'Logged out']); }
}
