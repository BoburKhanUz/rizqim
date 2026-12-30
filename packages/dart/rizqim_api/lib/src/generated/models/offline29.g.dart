// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'offline29.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Offline29 _$Offline29FromJson(Map<String, dynamic> json) => Offline29(
  localNumber: json['local_number'] as String?,
  createdAt: json['created_at'] as String?,
  syncedAt: json['synced_at'] as String?,
  flags: (json['flags'] as List<dynamic>)
      .map((e) => Flags34.fromJson(e as Map<String, dynamic>))
      .toList(),
);

Map<String, dynamic> _$Offline29ToJson(Offline29 instance) => <String, dynamic>{
  'local_number': instance.localNumber,
  'created_at': instance.createdAt,
  'synced_at': instance.syncedAt,
  'flags': instance.flags,
};
