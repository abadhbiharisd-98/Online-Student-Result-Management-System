<?php
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}
ini_set('display_errors', 0);

class Action
{
    private ?mysqli $db = null;

    public function __construct()
    {
        ob_start();
        include 'db_connect.php';
        $this->db = ($conn instanceof mysqli && !$conn->connect_errno) ? $conn : null;
    }

    public function __destruct()
    {
        if ($this->db instanceof mysqli) {
            @$this->db->close();
        }
        if (ob_get_level() > 0) {
            @ob_end_flush();
        }
    }

    private function ensureUploadDir(): string
    {
        $dir = __DIR__ . DIRECTORY_SEPARATOR . 'assets' . DIRECTORY_SEPARATOR . 'uploads' . DIRECTORY_SEPARATOR;
        if (!is_dir($dir)) {
            @mkdir($dir, 0755, true);
        }
        return $dir;
    }

    private function escape(string $val): string
    {
        return $this->db instanceof mysqli ? $this->db->real_escape_string($val) : addslashes($val);
    }

    public function login()
    {
        if (!($this->db instanceof mysqli)) {
            return 2;
        }
        $username = $this->escape($_POST['username'] ?? '');
        $password = (string)($_POST['password'] ?? '');
        $qry = $this->db->query("SELECT *,concat(firstname,' ',lastname) as name FROM users where username = '" . $username . "' and password = '" . md5($password) . "' and type= 1 ");
        if ($qry && $qry instanceof mysqli_result && $qry->num_rows > 0) {
            $row = $qry->fetch_array();
            if (is_array($row)) {
                foreach ($row as $key => $value) {
                    if ($key != 'password' && !is_numeric($key)) {
                        $_SESSION['login_' . $key] = $value;
                    }
                }
            }
            return 1;
        }
        return 2;
    }

    public function logout()
    {
        session_destroy();
        foreach ($_SESSION as $key => $value) {
            unset($_SESSION[$key]);
        }
        header("Location: login.php");
        exit;
    }

    public function logout2()
    {
        return $this->logout();
    }

    public function login2()
    {
        if (!($this->db instanceof mysqli)) {
            return 3;
        }
        $student_code = $this->escape($_POST['student_code'] ?? '');
        $qry = $this->db->query("SELECT *,concat(lastname,', ',firstname,' ',middlename) as name FROM students where student_code = '" . $student_code . "' ");
        if ($qry && $qry instanceof mysqli_result && $qry->num_rows > 0) {
            $row = $qry->fetch_array();
            if (is_array($row)) {
                foreach ($row as $key => $value) {
                    if ($key != 'password' && !is_numeric($key)) {
                        $_SESSION['rs_' . $key] = $value;
                    }
                }
            }
            return 1;
        }
        return 3;
    }

    public function save_user()
    {
        if (!($this->db instanceof mysqli)) {
            return 0;
        }
        $id = $_POST['id'] ?? '';
        $cpass = $_POST['cpass'] ?? '';
        $password = $_POST['password'] ?? '';
        $email = $this->escape((string)($_POST['email'] ?? ''));

        $data = "";
        foreach ($_POST as $k => $v) {
            if (!in_array($k, array('id', 'cpass', 'password')) && !is_numeric($k)) {
                $escaped = $this->escape((string)$v);
                if (empty($data)) {
                    $data .= " $k='$escaped' ";
                } else {
                    $data .= ", $k='$escaped' ";
                }
            }
        }
        if (!empty($cpass) && !empty($password)) {
            $data .= ", password=md5('" . $this->escape((string)$password) . "') ";
        }
        if (!empty($email)) {
            $chk = $this->db->query("SELECT * FROM users where email ='$email' " . (!empty($id) ? " and id != " . intval($id) . " " : ''));
            if ($chk && $chk instanceof mysqli_result && $chk->num_rows > 0) {
                return 2;
            }
        }
        if (isset($_FILES['img']) && !empty($_FILES['img']['tmp_name'])) {
            $fname = strtotime(date('y-m-d H:i')) . '_' . basename($_FILES['img']['name']);
            $move = move_uploaded_file($_FILES['img']['tmp_name'], $this->ensureUploadDir() . $fname);
            if ($move) {
                $data .= ", avatar = '" . $this->escape($fname) . "' ";
            }
        }
        if (empty($id)) {
            $save = $this->db->query("INSERT INTO users set $data");
        } else {
            $save = $this->db->query("UPDATE users set $data where id = " . intval($id));
        }

        if ($save) {
            return 1;
        }
        return 0;
    }

    public function signup()
    {
        if (!($this->db instanceof mysqli)) {
            return 0;
        }
        $id = $_POST['id'] ?? '';
        $email = $this->escape((string)($_POST['email'] ?? ''));

        $data = "";
        foreach ($_POST as $k => $v) {
            if (!in_array($k, array('id', 'cpass')) && !is_numeric($k)) {
                if ($k == 'password') {
                    if (empty($v)) {
                        continue;
                    }
                    $v = md5((string)$v);
                }
                $escaped = $this->escape((string)$v);
                if (empty($data)) {
                    $data .= " $k='$escaped' ";
                } else {
                    $data .= ", $k='$escaped' ";
                }
            }
        }

        if (!empty($email)) {
            $chk = $this->db->query("SELECT * FROM users where email ='$email' " . (!empty($id) ? " and id != " . intval($id) . " " : ''));
            if ($chk && $chk instanceof mysqli_result && $chk->num_rows > 0) {
                return 2;
            }
        }
        if (isset($_FILES['img']) && !empty($_FILES['img']['tmp_name'])) {
            $fname = strtotime(date('y-m-d H:i')) . '_' . basename($_FILES['img']['name']);
            $move = move_uploaded_file($_FILES['img']['tmp_name'], $this->ensureUploadDir() . $fname);
            if ($move) {
                $data .= ", avatar = '" . $this->escape($fname) . "' ";
            }
        }
        if (empty($id)) {
            $save = $this->db->query("INSERT INTO users set $data");
        } else {
            $save = $this->db->query("UPDATE users set $data where id = " . intval($id));
        }

        if ($save) {
            if (empty($id)) {
                $id = $this->db->insert_id;
            }
            foreach ($_POST as $key => $value) {
                if (!in_array($key, array('id', 'cpass', 'password')) && !is_numeric($key)) {
                    $_SESSION['login_' . $key] = $value;
                }
            }
            $_SESSION['login_id'] = $id;
            return 1;
        }
        return 0;
    }

    public function update_user()
    {
        if (!($this->db instanceof mysqli)) {
            return 0;
        }
        $id = $_POST['id'] ?? '';
        $username = $this->escape((string)($_POST['username'] ?? ''));

        $data = "";
        foreach ($_POST as $k => $v) {
            if (!in_array($k, array('id', 'cpass', 'table')) && !is_numeric($k)) {
                if ($k == 'password') {
                    if (empty($v)) {
                        continue;
                    }
                    $v = md5((string)$v);
                }
                $escaped = $this->escape((string)$v);
                if (empty($data)) {
                    $data .= " $k='$escaped' ";
                } else {
                    $data .= ", $k='$escaped' ";
                }
            }
        }
        $fname = '';
        if (isset($_FILES['img']) && !empty($_FILES['img']['tmp_name'])) {
            $fname = strtotime(date('y-m-d H:i')) . '_' . basename($_FILES['img']['name']);
            $move = move_uploaded_file($_FILES['img']['tmp_name'], $this->ensureUploadDir() . $fname);
            if ($move) {
                $data .= ", avatar = '" . $this->escape($fname) . "' ";
            }
        }
        $chk = $this->db->query("SELECT * FROM users where username ='$username' " . (!empty($id) ? " and id != " . intval($id) . " " : ''));
        if ($chk && $chk instanceof mysqli_result && $chk->num_rows > 0) {
            return 2;
        }
        if (empty($id)) {
            $save = $this->db->query("INSERT INTO users set $data");
        } else {
            $save = $this->db->query("UPDATE users set $data where id = " . intval($id));
        }

        if ($save) {
            foreach ($_POST as $key => $value) {
                if ($key != 'password' && !is_numeric($key)) {
                    $_SESSION['login_' . $key] = $value;
                }
            }
            if (!empty($fname)) {
                $_SESSION['login_avatar'] = $fname;
            }
            return 1;
        }
        return 0;
    }

    public function delete_user()
    {
        if (!($this->db instanceof mysqli)) {
            return 0;
        }
        $id = intval($_POST['id'] ?? 0);
        $delete = $this->db->query("DELETE FROM users where id = " . $id);
        if ($delete) {
            return 1;
        }
        return 0;
    }

    public function save_system_settings()
    {
        if (!($this->db instanceof mysqli)) {
            return 0;
        }
        $data = '';
        foreach ($_POST as $k => $v) {
            if (!is_numeric($k) && $k !== 'id') {
                $escaped = $this->escape((string)$v);
                if (empty($data)) {
                    $data .= " $k='$escaped' ";
                } else {
                    $data .= ", $k='$escaped' ";
                }
            }
        }
        $fname = '';
        if (isset($_FILES['cover']) && !empty($_FILES['cover']['tmp_name'])) {
            $fname = strtotime(date('y-m-d H:i')) . '_' . basename($_FILES['cover']['name']);
            $move = move_uploaded_file($_FILES['cover']['tmp_name'], $this->ensureUploadDir() . $fname);
            if ($move) {
                $data .= ", cover_img = '" . $this->escape($fname) . "' ";
            }
        }
        $chk = $this->db->query("SELECT * FROM system_settings");
        if ($chk && $chk instanceof mysqli_result && $chk->num_rows > 0) {
            $row = $chk->fetch_array();
            $save = $this->db->query("UPDATE system_settings set $data where id =" . intval($row['id']));
        } else {
            $save = $this->db->query("INSERT INTO system_settings set $data");
        }
        if ($save) {
            foreach ($_POST as $k => $v) {
                if (!is_numeric($k)) {
                    $_SESSION['system'][$k] = $v;
                }
            }
            if (!empty($fname)) {
                $_SESSION['system']['cover_img'] = $fname;
            }
            return 1;
        }
        return 0;
    }

    public function save_image()
    {
        if (!isset($_FILES['file']) || empty($_FILES['file']['tmp_name'])) {
            return '';
        }
        $tmp_name = $_FILES['file']['tmp_name'];
        $name = basename($_FILES['file']['name']);
        $fname = strtotime(date("Y-m-d H:i")) . "_" . str_replace(" ", "-", $name);
        $move = move_uploaded_file($tmp_name, $this->ensureUploadDir() . $fname);

        $protocol = 'http';
        if (!empty($_SERVER['HTTP_X_FORWARDED_PROTO'])) {
            $protocol = strtolower(explode(',', $_SERVER['HTTP_X_FORWARDED_PROTO'])[0]);
        } elseif (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') {
            $protocol = 'https';
        }
        $hostName = preg_replace('/:10000$/', '', $_SERVER['HTTP_HOST'] ?? 'localhost');
        if ($move) {
            return $protocol . '://' . $hostName . '/assets/uploads/' . $fname;
        }
        return '';
    }

    public function save_class()
    {
        if (!($this->db instanceof mysqli)) {
            return 0;
        }
        $id = intval($_POST['id'] ?? 0);
        $level = $this->escape((string)($_POST['level'] ?? ''));
        $section = $this->escape((string)($_POST['section'] ?? ''));

        $data = "";
        foreach ($_POST as $k => $v) {
            if (!in_array($k, array('id')) && !is_numeric($k)) {
                $escaped = $this->escape((string)$v);
                if (empty($data)) {
                    $data .= " $k='$escaped' ";
                } else {
                    $data .= ", $k='$escaped' ";
                }
            }
        }
        $chk = $this->db->query("SELECT * FROM classes where level ='$level' and section = '$section' and id != '$id' ");
        if ($chk && $chk instanceof mysqli_result && $chk->num_rows > 0) {
            return 2;
        }
        if (empty($id)) {
            $save = $this->db->query("INSERT INTO classes set $data");
        } else {
            $save = $this->db->query("UPDATE classes set $data where id = $id");
        }
        if ($save) {
            return 1;
        }
        return 0;
    }

    public function delete_class()
    {
        if (!($this->db instanceof mysqli)) {
            return 0;
        }
        $id = intval($_POST['id'] ?? 0);
        $delete = $this->db->query("DELETE FROM classes where id = $id");
        if ($delete) {
            return 1;
        }
        return 0;
    }

    public function save_subject()
    {
        if (!($this->db instanceof mysqli)) {
            return 0;
        }
        $id = intval($_POST['id'] ?? 0);
        $subject_code = $this->escape((string)($_POST['subject_code'] ?? ''));

        $data = "";
        foreach ($_POST as $k => $v) {
            if (!in_array($k, array('id')) && !is_numeric($k)) {
                $escaped = $this->escape((string)$v);
                if (empty($data)) {
                    $data .= " $k='$escaped' ";
                } else {
                    $data .= ", $k='$escaped' ";
                }
            }
        }
        $chk = $this->db->query("SELECT * FROM subjects where subject_code ='$subject_code' and id != '$id' ");
        if ($chk && $chk instanceof mysqli_result && $chk->num_rows > 0) {
            return 2;
        }
        if (empty($id)) {
            $save = $this->db->query("INSERT INTO subjects set $data");
        } else {
            $save = $this->db->query("UPDATE subjects set $data where id = $id");
        }
        if ($save) {
            return 1;
        }
        return 0;
    }

    public function delete_subject()
    {
        if (!($this->db instanceof mysqli)) {
            return 0;
        }
        $id = intval($_POST['id'] ?? 0);
        $delete = $this->db->query("DELETE FROM subjects where id = $id");
        if ($delete) {
            return 1;
        }
        return 0;
    }

    public function save_student()
    {
        if (!($this->db instanceof mysqli)) {
            return 0;
        }
        $id = intval($_POST['id'] ?? 0);
        $student_code = $this->escape((string)($_POST['student_code'] ?? ''));

        $data = "";
        foreach ($_POST as $k => $v) {
            if (!in_array($k, array('id', 'areas_id')) && !is_numeric($k)) {
                if ($k == 'description') {
                    $v = htmlentities(str_replace("'", "&#x2019;", (string)$v));
                }
                $escaped = $this->escape((string)$v);
                if (empty($data)) {
                    $data .= " $k='$escaped' ";
                } else {
                    $data .= ", $k='$escaped' ";
                }
            }
        }
        $chk = $this->db->query("SELECT * FROM students where student_code ='$student_code' and id != '$id' ");
        if ($chk && $chk instanceof mysqli_result && $chk->num_rows > 0) {
            return 2;
        }
        if (empty($id)) {
            $save = $this->db->query("INSERT INTO students set $data");
        } else {
            $save = $this->db->query("UPDATE students set $data where id = $id");
        }
        if ($save) {
            return 1;
        }
        return 0;
    }

    public function delete_student()
    {
        if (!($this->db instanceof mysqli)) {
            return 0;
        }
        $id = intval($_POST['id'] ?? 0);
        $delete = $this->db->query("DELETE FROM students where id = $id");
        if ($delete) {
            return 1;
        }
        return 0;
    }

    public function save_result()
    {
        if (!($this->db instanceof mysqli)) {
            return 0;
        }
        $id = intval($_POST['id'] ?? 0);
        $student_id = intval($_POST['student_id'] ?? 0);
        $class_id = intval($_POST['class_id'] ?? 0);
        $subject_id = $_POST['subject_id'] ?? [];
        $mark = $_POST['mark'] ?? [];

        $data = "";
        foreach ($_POST as $k => $v) {
            if (!in_array($k, array('id', 'mark', 'subject_id')) && !is_numeric($k)) {
                $escaped = $this->escape((string)$v);
                if (empty($data)) {
                    $data .= " $k='$escaped' ";
                } else {
                    $data .= ", $k='$escaped' ";
                }
            }
        }
        $chk = $this->db->query("SELECT * FROM results where student_id ='$student_id' and class_id='$class_id' and id != '$id' ");
        if ($chk && $chk instanceof mysqli_result && $chk->num_rows > 0) {
            return 2;
        }
        if (empty($id)) {
            $save = $this->db->query("INSERT INTO results set $data");
        } else {
            $save = $this->db->query("UPDATE results set $data where id = $id");
        }
        if ($save) {
            $id = empty($id) ? $this->db->insert_id : $id;
            $this->db->query("DELETE FROM result_items where result_id = $id");
            if (is_array($subject_id)) {
                foreach ($subject_id as $k => $v) {
                    $sid = intval($v);
                    $mval = floatval($mark[$k] ?? 0);
                    $itemData = " result_id = $id, subject_id = $sid, mark = '$mval' ";
                    $this->db->query("INSERT INTO result_items set $itemData");
                }
            }
            return 1;
        }
        return 0;
    }

    public function delete_result()
    {
        if (!($this->db instanceof mysqli)) {
            return 0;
        }
        $id = intval($_POST['id'] ?? 0);
        $delete = $this->db->query("DELETE FROM results where id = $id");
        if ($delete) {
            return 1;
        }
        return 0;
    }
}
