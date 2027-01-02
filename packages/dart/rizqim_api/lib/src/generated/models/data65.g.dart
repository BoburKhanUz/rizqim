// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'data65.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Data65 _$Data65FromJson(Map<String, dynamic> json) => Data65(
  uuid: json['uuid'] as String,
  state: DeliveryState.fromJson(json['state'] as String),
  version: (json['version'] as num).toInt(),
);

Map<String, dynamic> _$Data65ToJson(Data65 instance) => <String, dynamic>{
  'uuid': instance.uuid,
  'state': instance.state,
  'version': instance.version,
};
