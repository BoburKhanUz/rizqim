// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'data159.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Data159 _$Data159FromJson(Map<String, dynamic> json) => Data159(
  km: (json['km'] as num).toInt(),
  fee: json['fee'] as String,
  reachable: json['reachable'] as bool?,
);

Map<String, dynamic> _$Data159ToJson(Data159 instance) => <String, dynamic>{
  'km': instance.km,
  'fee': instance.fee,
  'reachable': instance.reachable,
};
