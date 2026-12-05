<?php
/** Minimal MikroTik RouterOS API client (plain API, port 8728; v6.43+ login). */
class RouterOS {
    private $sock;

    public function connect($host, $port, $user, $pass, $timeout = 5) {
        $this->sock = @stream_socket_client("tcp://$host:$port", $errno, $errstr, $timeout);
        if (!$this->sock) throw new RuntimeException("Router unreachable: $errstr");
        stream_set_timeout($this->sock, $timeout);
        $this->command('/login', ['name' => $user, 'password' => $pass]);
    }

    /** Send a command; returns the list of !re rows (each an assoc array). Throws on !trap/!fatal. */
    public function command($cmd, array $attrs = [], array $queries = []) {
        $this->writeWord($cmd);
        foreach ($attrs as $k => $v) $this->writeWord("=$k=$v");
        foreach ($queries as $k => $v) $this->writeWord("?$k=$v");
        $this->writeWord('');

        $rows = [];
        while (true) {
            $words = [];
            while (($w = $this->readWord()) !== '') $words[] = $w;
            if (!$words) continue;
            $type = array_shift($words);
            $row = [];
            foreach ($words as $w) {
                if ($w !== '' && $w[0] === '=' && ($p = strpos($w, '=', 1)) !== false) $row[substr($w, 1, $p - 1)] = substr($w, $p + 1);
            }
            if ($type === '!re') $rows[] = $row;
            elseif ($type === '!done') return $rows;
            elseif ($type === '!trap' || $type === '!fatal') throw new RuntimeException('Router error: ' . ($row['message'] ?? $type));
        }
    }

    public function identity() {
        $r = $this->command('/system/identity/print');
        return $r[0]['name'] ?? '';
    }

    /** Remove a user from the hotspot active list. */
    public function disconnectUser($username) {
        foreach ($this->command('/ip/hotspot/active/print', [], ['user' => $username]) as $row) {
            if (isset($row['.id'])) $this->command('/ip/hotspot/active/remove', ['.id' => $row['.id']]);
        }
    }

    public function disconnect() { if ($this->sock) { fclose($this->sock); $this->sock = null; } }

    private function writeWord($w) {
        $len = strlen($w);
        if ($len < 0x80) $enc = chr($len);
        elseif ($len < 0x4000) $enc = chr(($len >> 8) | 0x80) . chr($len & 0xFF);
        elseif ($len < 0x200000) $enc = chr(($len >> 16) | 0xC0) . chr(($len >> 8) & 0xFF) . chr($len & 0xFF);
        elseif ($len < 0x10000000) $enc = chr(($len >> 24) | 0xE0) . chr(($len >> 16) & 0xFF) . chr(($len >> 8) & 0xFF) . chr($len & 0xFF);
        else $enc = chr(0xF0) . chr(($len >> 24) & 0xFF) . chr(($len >> 16) & 0xFF) . chr(($len >> 8) & 0xFF) . chr($len & 0xFF);
        fwrite($this->sock, $enc . $w);
    }

    private function readBytes($n) {
        $buf = '';
        while (strlen($buf) < $n) {
            $chunk = fread($this->sock, $n - strlen($buf));
            if ($chunk === false || $chunk === '') throw new RuntimeException('Router connection lost');
            $buf .= $chunk;
        }
        return $buf;
    }

    private function readWord() {
        $c = ord($this->readBytes(1));
        if (($c & 0x80) === 0) $len = $c;
        elseif (($c & 0xC0) === 0x80) $len = (($c & 0x3F) << 8) | ord($this->readBytes(1));
        elseif (($c & 0xE0) === 0xC0) { $b = $this->readBytes(2); $len = (($c & 0x1F) << 16) | (ord($b[0]) << 8) | ord($b[1]); }
        elseif (($c & 0xF0) === 0xE0) { $b = $this->readBytes(3); $len = (($c & 0x0F) << 24) | (ord($b[0]) << 16) | (ord($b[1]) << 8) | ord($b[2]); }
        else { $b = $this->readBytes(4); $len = (ord($b[0]) << 24) | (ord($b[1]) << 16) | (ord($b[2]) << 8) | ord($b[3]); }
        return $len === 0 ? '' : $this->readBytes($len);
    }
}
