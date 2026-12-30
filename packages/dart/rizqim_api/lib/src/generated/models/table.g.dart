// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'table.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Table _$TableFromJson(Map<String, dynamic> json) => Table(
  km: (json['km'] as num).toInt(),
  fee: json['fee'] as String,
  reachable: json['reachable'] as bool?,
);

Map<String, dynamic> _$TableToJson(Table instance) => <String, dynamic>{
  'km': instance.km,
  'fee': instance.fee,
  'reachable': instance.reachable,
};
