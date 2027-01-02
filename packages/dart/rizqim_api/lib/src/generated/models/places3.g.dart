// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'places3.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Places3 _$Places3FromJson(Map<String, dynamic> json) => Places3(
  tableId: (json['table_id'] as num).toInt(),
  hallId: (json['hall_id'] as num).toInt(),
  roomFee: json['room_fee'] as String,
  minSpend: json['min_spend'] as String,
  minSpendMode: json['min_spend_mode'] as String,
);

Map<String, dynamic> _$Places3ToJson(Places3 instance) => <String, dynamic>{
  'table_id': instance.tableId,
  'hall_id': instance.hallId,
  'room_fee': instance.roomFee,
  'min_spend': instance.minSpend,
  'min_spend_mode': instance.minSpendMode,
};
