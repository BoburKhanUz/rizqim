// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'combo4.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Combo4 _$Combo4FromJson(Map<String, dynamic> json) => Combo4(
  optionId: json['option_id'] as String,
  quantity: (json['quantity'] as num?)?.toInt(),
  modifiers: (json['modifiers'] as List<dynamic>?)
      ?.map((e) => e as String)
      .toList(),
);

Map<String, dynamic> _$Combo4ToJson(Combo4 instance) => <String, dynamic>{
  'option_id': instance.optionId,
  'quantity': instance.quantity,
  'modifiers': instance.modifiers,
};
