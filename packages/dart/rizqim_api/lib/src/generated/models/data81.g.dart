// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'data81.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Data81 _$Data81FromJson(Map<String, dynamic> json) => Data81(
  state: DeliveryState.fromJson(json['state'] as String),
  version: (json['version'] as num).toInt(),
);

Map<String, dynamic> _$Data81ToJson(Data81 instance) => <String, dynamic>{
  'state': instance.state,
  'version': instance.version,
};
