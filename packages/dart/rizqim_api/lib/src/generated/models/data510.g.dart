// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'data510.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Data510 _$Data510FromJson(Map<String, dynamic> json) => Data510(
  source: Source.fromJson(json['source'] as String),
  target: Target.fromJson(json['target'] as Map<String, dynamic>),
  itemId: (json['item_id'] as num).toInt(),
  sourceClosed: json['source_closed'] as bool,
  lostDiscount: json['lost_discount'] as String?,
  lostWaived: (json['lost_waived'] as List<dynamic>)
      .map((e) => LostWaived.fromJson(e as Map<String, dynamic>))
      .toList(),
);

Map<String, dynamic> _$Data510ToJson(Data510 instance) => <String, dynamic>{
  'source': instance.source,
  'target': instance.target,
  'item_id': instance.itemId,
  'source_closed': instance.sourceClosed,
  'lost_discount': instance.lostDiscount,
  'lost_waived': instance.lostWaived,
};
