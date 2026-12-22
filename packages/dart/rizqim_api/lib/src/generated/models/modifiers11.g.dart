// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'modifiers11.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Modifiers11 _$Modifiers11FromJson(Map<String, dynamic> json) => Modifiers11(
  modifierId: (json['modifier_id'] as num).toInt(),
  quantity: (json['quantity'] as num?)?.toInt(),
);

Map<String, dynamic> _$Modifiers11ToJson(Modifiers11 instance) =>
    <String, dynamic>{
      'modifier_id': instance.modifierId,
      'quantity': instance.quantity,
    };
