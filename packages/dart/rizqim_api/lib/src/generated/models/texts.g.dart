// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'texts.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Texts _$TextsFromJson(Map<String, dynamic> json) => Texts(
  minDishes: (json['min_dishes'] as num?)?.toInt(),
  payText: json['pay_text'] as String?,
  officeContact: json['office_contact'] as String?,
);

Map<String, dynamic> _$TextsToJson(Texts instance) => <String, dynamic>{
  'min_dishes': instance.minDishes,
  'pay_text': instance.payText,
  'office_contact': instance.officeContact,
};
