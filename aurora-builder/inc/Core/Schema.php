<?php
namespace Litheme\Core;

final class Schema {
	public static function defaults(array $fields): array {
		return array_map([self::class,'default_for_field'],$fields);
	}

	public static function default_for_field(array $field): mixed {
		$d = $field['default'] ?? match ($field['type']) {
			'repeat','select-multi','list-lines'=>[], 'toggle'=>'0',
			'radio','select','visual-radio'=>(string)array_key_first($field['options']),
			'number','range'=>$field['min'] ?? 0,
			default=>''
		};
		if (empty($field['responsive'])) return $d;
		if (!is_array($d) || !isset($d['pc'])) return ['pc'=>$d,'tablet'=>$d,'mobile'=>$d];
		return ['pc'=>$d['pc'],'tablet'=>$d['tablet'] ?? $d['pc'],'mobile'=>$d['mobile'] ?? $d['tablet'] ?? $d['pc']];
	}
}
