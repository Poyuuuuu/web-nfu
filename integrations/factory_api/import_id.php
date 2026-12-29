<?php
// Optional original primary key, shared by the four import endpoints.
function factoryImportId(array $data): ?int {
 if (!array_key_exists('id',$data)) return null;
 $id=$data['id'];
 if ((!is_int($id)&&!is_string($id))||!preg_match('/^[1-9][0-9]*$/D',(string)$id)||strlen((string)$id)>10||(int)$id>2147483647) {
  http_response_code(422);
  echo json_encode(['success'=>false,'message'=>'id must be an integer from 1 to 2147483647']);
  exit;
 }
 return (int)$id;
}
