// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'lines36.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Lines36 _$Lines36FromJson(Map<String, dynamic> json) => Lines36(
  key: json['key'] as String,
  photo: (json['photo'] as num).toInt(),
  box: json['box'] == null
      ? null
      : Box11.fromJson(json['box'] as Map<String, dynamic>),
  printed: json['printed'] as String,
  printedPack: json['printed_pack'] as String?,
  ingredient: json['ingredient'] == null
      ? null
      : Ingredient7.fromJson(json['ingredient'] as Map<String, dynamic>),
  newValue: json['new'] == null
      ? null
      : NewValue6.fromJson(json['new'] as Map<String, dynamic>),
  quantity: json['quantity'] as String?,
  unit: StockRowUnit.fromJson(json['unit'] as String),
  unitLabel: json['unit_label'] as String,
  units: (json['units'] as List<dynamic>)
      .map((e) => Units5.fromJson(e as Map<String, dynamic>))
      .toList(),
  amount: json['amount'] as String?,
  unitPrice: json['unit_price'] as String?,
  lastPrice: json['last_price'] as String?,
  marks: (json['marks'] as List<dynamic>)
      .map((e) => StockLineMark.fromJson(e as String))
      .toList(),
  options: (json['options'] as List<dynamic>)
      .map((e) => Options12.fromJson(e as Map<String, dynamic>))
      .toList(),
  ask: json['ask'] == null
      ? null
      : StockLineAsk.fromJson(json['ask'] as String),
  pack: json['pack'] == null
      ? null
      : Pack5.fromJson(json['pack'] as Map<String, dynamic>),
  leaveOut: json['leave_out'] == null
      ? null
      : StockLineOut.fromJson(json['leave_out'] as String),
);

Map<String, dynamic> _$Lines36ToJson(Lines36 instance) => <String, dynamic>{
  'key': instance.key,
  'photo': instance.photo,
  'box': instance.box,
  'printed': instance.printed,
  'printed_pack': instance.printedPack,
  'ingredient': instance.ingredient,
  'new': instance.newValue,
  'quantity': instance.quantity,
  'unit': instance.unit,
  'unit_label': instance.unitLabel,
  'units': instance.units,
  'amount': instance.amount,
  'unit_price': instance.unitPrice,
  'last_price': instance.lastPrice,
  'marks': instance.marks,
  'options': instance.options,
  'ask': instance.ask,
  'pack': instance.pack,
  'leave_out': instance.leaveOut,
};
