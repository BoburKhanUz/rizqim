// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'dishes5.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Dishes5 _$Dishes5FromJson(Map<String, dynamic> json) => Dishes5(
  productId: (json['product_id'] as num).toInt(),
  productVariantId: (json['product_variant_id'] as num?)?.toInt(),
  productName: json['product_name'] as String?,
  variantName: json['variant_name'] as String?,
  reason: json['reason'] as String,
  reasonLabel: json['reason_label'] as String,
  quantity: json['quantity'] as String,
  unit: json['unit'] as String,
  amount: json['amount'] as String?,
  amountPartial: json['amount_partial'] as bool?,
);

Map<String, dynamic> _$Dishes5ToJson(Dishes5 instance) => <String, dynamic>{
  'product_id': instance.productId,
  'product_variant_id': instance.productVariantId,
  'product_name': instance.productName,
  'variant_name': instance.variantName,
  'reason': instance.reason,
  'reason_label': instance.reasonLabel,
  'quantity': instance.quantity,
  'unit': instance.unit,
  'amount': instance.amount,
  'amount_partial': instance.amountPartial,
};
