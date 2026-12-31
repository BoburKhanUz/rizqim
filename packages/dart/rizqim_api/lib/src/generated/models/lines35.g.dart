// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'lines35.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Lines35 _$Lines35FromJson(Map<String, dynamic> json) => Lines35(
  key: json['key'] as String,
  quantity: json['quantity'] as String,
  unit: StockRowUnit.fromJson(json['unit'] as String),
  ingredientId: (json['ingredient_id'] as num?)?.toInt(),
  newValue: json['new'] == null
      ? null
      : NewValue5.fromJson(json['new'] as Map<String, dynamic>),
  amount: json['amount'] as String?,
  packEach: json['pack_each'] as String?,
  stockQuantity: json['stock_quantity'] as String?,
  packConfirmed: json['pack_confirmed'] as bool?,
  free: json['free'] as bool?,
);

Map<String, dynamic> _$Lines35ToJson(Lines35 instance) => <String, dynamic>{
  'key': instance.key,
  'ingredient_id': instance.ingredientId,
  'new': instance.newValue,
  'quantity': instance.quantity,
  'unit': instance.unit,
  'amount': instance.amount,
  'pack_each': instance.packEach,
  'stock_quantity': instance.stockQuantity,
  'pack_confirmed': instance.packConfirmed,
  'free': instance.free,
};
