// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'lines71.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Lines71 _$Lines71FromJson(Map<String, dynamic> json) => Lines71(
  name: json['name'] as String,
  qty: json['qty'] as String,
  unit: json['unit'] as String?,
  price: json['price'] as String,
  total: json['total'] as String,
  modifiers: (json['modifiers'] as List<dynamic>)
      .map((e) => e as String)
      .toList(),
  note: json['note'] as String?,
);

Map<String, dynamic> _$Lines71ToJson(Lines71 instance) => <String, dynamic>{
  'name': instance.name,
  'qty': instance.qty,
  'unit': instance.unit,
  'price': instance.price,
  'total': instance.total,
  'modifiers': instance.modifiers,
  'note': instance.note,
};
