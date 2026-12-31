// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'data52.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Data52 _$Data52FromJson(Map<String, dynamic> json) => Data52(
  uuid: json['uuid'] as String,
  state: DeliveryState.fromJson(json['state'] as String),
  version: (json['version'] as num).toInt(),
);

Map<String, dynamic> _$Data52ToJson(Data52 instance) => <String, dynamic>{
  'uuid': instance.uuid,
  'state': instance.state,
  'version': instance.version,
};
