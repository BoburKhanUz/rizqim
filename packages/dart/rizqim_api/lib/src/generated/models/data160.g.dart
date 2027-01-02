// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'data160.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Data160 _$Data160FromJson(Map<String, dynamic> json) => Data160(
  km: (json['km'] as num).toInt(),
  fee: json['fee'] as String,
  reachable: json['reachable'] as bool?,
);

Map<String, dynamic> _$Data160ToJson(Data160 instance) => <String, dynamic>{
  'km': instance.km,
  'fee': instance.fee,
  'reachable': instance.reachable,
};
