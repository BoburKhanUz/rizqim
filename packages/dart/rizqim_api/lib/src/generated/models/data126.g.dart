// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'data126.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Data126 _$Data126FromJson(Map<String, dynamic> json) => Data126(
  id: (json['id'] as num).toInt(),
  code: json['code'] as String,
  name: json['name'] as String,
  channel: json['channel'],
  channelLabel: json['channel_label'] as String,
  startsAt: json['starts_at'] as String?,
  endsAt: json['ends_at'] as String?,
  isActive: json['is_active'] as bool,
  status: json['status'] as String,
  statusLabel: json['status_label'] as String,
  links: Links3.fromJson(json['links'] as Map<String, dynamic>),
  counts: Counts2.fromJson(json['counts'] as Map<String, dynamic>),
  createdAt: json['created_at'] as String?,
);

Map<String, dynamic> _$Data126ToJson(Data126 instance) => <String, dynamic>{
  'id': instance.id,
  'code': instance.code,
  'name': instance.name,
  'channel': instance.channel,
  'channel_label': instance.channelLabel,
  'starts_at': instance.startsAt,
  'ends_at': instance.endsAt,
  'is_active': instance.isActive,
  'status': instance.status,
  'status_label': instance.statusLabel,
  'links': instance.links,
  'counts': instance.counts,
  'created_at': instance.createdAt,
};
