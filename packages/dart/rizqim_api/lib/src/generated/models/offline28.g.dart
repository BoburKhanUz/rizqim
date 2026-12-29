// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'offline28.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Offline28 _$Offline28FromJson(Map<String, dynamic> json) => Offline28(
  localNumber: json['local_number'] as String?,
  createdAt: json['created_at'] as String?,
  syncedAt: json['synced_at'] as String?,
  flags: (json['flags'] as List<dynamic>)
      .map((e) => Flags30.fromJson(e as Map<String, dynamic>))
      .toList(),
);

Map<String, dynamic> _$Offline28ToJson(Offline28 instance) => <String, dynamic>{
  'local_number': instance.localNumber,
  'created_at': instance.createdAt,
  'synced_at': instance.syncedAt,
  'flags': instance.flags,
};
