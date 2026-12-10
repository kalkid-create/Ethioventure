<?php
class Startup {
    public function all(): array {
        return db()->query('SELECT * FROM startups ORDER BY id DESC')->fetchAll();
    }
}
