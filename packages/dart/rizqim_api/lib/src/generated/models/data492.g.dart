// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'data492.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Data492 _$Data492FromJson(Map<String, dynamic> json) => Data492(
  source: Source.fromJson(json['source'] as String),
  target: Target.fromJson(json['target'] as Map<String, dynamic>),
  itemId: (json['item_id'] as num).toInt(),
  sourceClosed: json['source_closed'] as bool,
  lostDiscount: json['lost_discount'] as String?,
  lostWaived: (json['lost_waived'] as List<dynamic>)
      .map((e) => LostWaived.fromJson(e as Map<String, dynamic>))
      .toList(),
);

Map<String, dynamic> _$Data492ToJson(Data492 instance) => <String, dynamic>{
  'source': instance.source,
  'target': instance.target,
  'item_id': instance.itemId,
  'source_closed': instance.sourceClosed,
  'lost_discount': instance.lostDiscount,
  'lost_waived': instance.lostWaived,
};
