<?php
include 'db_connect.php';
$res = (is_db_conn($conn) && isset($_GET['id'])) ? $conn->query("SELECT * FROM students where id = ".intval($_GET['id'])) : false;
if(is_db_result($res) && $res->num_rows > 0){
	$qry = $res->fetch_array();
	if(is_array($qry)){
		foreach($qry as $k => $v){
			$$k = $v;
		}
	}
}
include 'new_student.php';
?>