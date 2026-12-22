// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'modifiers10.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Modifiers10 _$Modifiers10FromJson(Map<String, dynamic> json) => Modifiers10(
  modifierId: (json['modifier_id'] as num).toInt(),
  quantity: (json['quantity'] as num?)?.toInt(),
);

Map<String, dynamic> _$Modifiers10ToJson(Modifiers10 instance) =>
    <String, dynamic>{
      'modifier_id': instance.modifierId,
      'quantity': instance.quantity,
    };
