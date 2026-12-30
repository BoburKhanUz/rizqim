// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'table2.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Table2 _$Table2FromJson(Map<String, dynamic> json) => Table2(
  km: (json['km'] as num).toInt(),
  fee: json['fee'] as String,
  reachable: json['reachable'] as bool?,
);

Map<String, dynamic> _$Table2ToJson(Table2 instance) => <String, dynamic>{
  'km': instance.km,
  'fee': instance.fee,
  'reachable': instance.reachable,
};
