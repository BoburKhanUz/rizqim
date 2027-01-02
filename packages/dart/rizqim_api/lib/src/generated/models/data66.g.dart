// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'data66.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Data66 _$Data66FromJson(Map<String, dynamic> json) => Data66(
  uuid: json['uuid'] as String,
  state: DeliveryState.fromJson(json['state'] as String),
  version: (json['version'] as num).toInt(),
);

Map<String, dynamic> _$Data66ToJson(Data66 instance) => <String, dynamic>{
  'uuid': instance.uuid,
  'state': instance.state,
  'version': instance.version,
};
