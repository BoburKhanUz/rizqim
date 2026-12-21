// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'by_actor.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

ByActor _$ByActorFromJson(Map<String, dynamic> json) => ByActor(
  actor: json['actor'] as String,
  label: json['label'] as String,
  count: (json['count'] as num).toInt(),
  lostRevenue: json['lost_revenue'] as String,
);

Map<String, dynamic> _$ByActorToJson(ByActor instance) => <String, dynamic>{
  'actor': instance.actor,
  'label': instance.label,
  'count': instance.count,
  'lost_revenue': instance.lostRevenue,
};
