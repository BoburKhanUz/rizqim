// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'data149.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Data149 _$Data149FromJson(Map<String, dynamic> json) => Data149(
  km: (json['km'] as num).toInt(),
  fee: json['fee'] as String,
  reachable: json['reachable'] as bool?,
);

Map<String, dynamic> _$Data149ToJson(Data149 instance) => <String, dynamic>{
  'km': instance.km,
  'fee': instance.fee,
  'reachable': instance.reachable,
};
