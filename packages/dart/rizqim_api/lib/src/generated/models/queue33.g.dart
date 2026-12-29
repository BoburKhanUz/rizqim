// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'queue33.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Queue33 _$Queue33FromJson(Map<String, dynamic> json) => Queue33(
  size: (json['size'] as num?)?.toInt(),
  oldestAt: json['oldest_at'] == null
      ? null
      : DateTime.parse(json['oldest_at'] as String),
);

Map<String, dynamic> _$Queue33ToJson(Queue33 instance) => <String, dynamic>{
  'size': instance.size,
  'oldest_at': instance.oldestAt?.toIso8601String(),
};
