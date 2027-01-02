// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'places2.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Places2 _$Places2FromJson(Map<String, dynamic> json) => Places2(
  name: json['name'] as String,
  address: json['address'] as String?,
  badge: AgentSimilarBadge.fromJson(json['badge'] as String),
  until: json['until'] as String?,
);

Map<String, dynamic> _$Places2ToJson(Places2 instance) => <String, dynamic>{
  'name': instance.name,
  'address': instance.address,
  'badge': instance.badge,
  'until': instance.until,
};
