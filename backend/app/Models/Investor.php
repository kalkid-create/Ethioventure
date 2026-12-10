<?php
class Investor {
    public function all(): array {
        return db()->query('SELECT * FROM investors ORDER BY id DESC')->fetchAll();
    }
}
