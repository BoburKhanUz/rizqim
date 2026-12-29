// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'data19.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Data19 _$Data19FromJson(Map<String, dynamic> json) => Data19(
  state: DeliveryState.fromJson(json['state'] as String),
  version: (json['version'] as num).toInt(),
);

Map<String, dynamic> _$Data19ToJson(Data19 instance) => <String, dynamic>{
  'state': instance.state,
  'version': instance.version,
};
