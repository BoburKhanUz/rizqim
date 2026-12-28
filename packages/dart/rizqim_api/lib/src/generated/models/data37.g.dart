// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'data37.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Data37 _$Data37FromJson(Map<String, dynamic> json) => Data37(
  uuid: json['uuid'] as String,
  state: DeliveryState.fromJson(json['state'] as String),
  version: (json['version'] as num).toInt(),
);

Map<String, dynamic> _$Data37ToJson(Data37 instance) => <String, dynamic>{
  'uuid': instance.uuid,
  'state': instance.state,
  'version': instance.version,
};
