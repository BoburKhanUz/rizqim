// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'data49.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Data49 _$Data49FromJson(Map<String, dynamic> json) => Data49(
  uuid: json['uuid'] as String,
  state: DeliveryState.fromJson(json['state'] as String),
  version: (json['version'] as num).toInt(),
);

Map<String, dynamic> _$Data49ToJson(Data49 instance) => <String, dynamic>{
  'uuid': instance.uuid,
  'state': instance.state,
  'version': instance.version,
};
