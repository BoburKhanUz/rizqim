// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'start.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Start _$StartFromJson(Map<String, dynamic> json) => Start(
  kind: StartKind.fromJson(json['kind'] as String),
  storeUuid: json['store_uuid'] as String?,
);

Map<String, dynamic> _$StartToJson(Start instance) => <String, dynamic>{
  'kind': instance.kind,
  'store_uuid': instance.storeUuid,
};
