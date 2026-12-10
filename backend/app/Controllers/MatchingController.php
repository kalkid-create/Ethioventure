<?php
class MatchingController {
    public function index(): void { json_response(['items' => []]); }
    public function show(): void { json_response(['item' => null]); }
}
