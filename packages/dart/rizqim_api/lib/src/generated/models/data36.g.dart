// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'data36.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Data36 _$Data36FromJson(Map<String, dynamic> json) => Data36(
  uuid: json['uuid'] as String,
  state: DeliveryState.fromJson(json['state'] as String),
  version: (json['version'] as num).toInt(),
);

Map<String, dynamic> _$Data36ToJson(Data36 instance) => <String, dynamic>{
  'uuid': instance.uuid,
  'state': instance.state,
  'version': instance.version,
};
