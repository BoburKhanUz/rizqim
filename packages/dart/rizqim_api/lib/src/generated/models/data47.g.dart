// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'data47.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Data47 _$Data47FromJson(Map<String, dynamic> json) => Data47(
  uuid: json['uuid'] as String,
  state: DeliveryState.fromJson(json['state'] as String),
  version: (json['version'] as num).toInt(),
);

Map<String, dynamic> _$Data47ToJson(Data47 instance) => <String, dynamic>{
  'uuid': instance.uuid,
  'state': instance.state,
  'version': instance.version,
};
