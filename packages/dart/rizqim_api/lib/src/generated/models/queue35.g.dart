// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'queue35.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Queue35 _$Queue35FromJson(Map<String, dynamic> json) => Queue35(
  size: (json['size'] as num?)?.toInt(),
  oldestAt: json['oldest_at'] == null
      ? null
      : DateTime.parse(json['oldest_at'] as String),
);

Map<String, dynamic> _$Queue35ToJson(Queue35 instance) => <String, dynamic>{
  'size': instance.size,
  'oldest_at': instance.oldestAt?.toIso8601String(),
};
