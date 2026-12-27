// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'receipts3.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Receipts3 _$Receipts3FromJson(Map<String, dynamic> json) => Receipts3(
  uuid: json['uuid'] as String?,
  type: json['type'] as String,
  status: json['status'] as String,
  provider: json['provider'] as String?,
  url: json['url'] as String?,
  issuedAt: json['issued_at'] as String?,
);

Map<String, dynamic> _$Receipts3ToJson(Receipts3 instance) => <String, dynamic>{
  'uuid': instance.uuid,
  'type': instance.type,
  'status': instance.status,
  'provider': instance.provider,
  'url': instance.url,
  'issued_at': instance.issuedAt,
};
