// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'data40.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Data40 _$Data40FromJson(Map<String, dynamic> json) => Data40(
  subtotal: json['subtotal'] as String,
  discount: json['discount'] as String,
  deliveryPrice: json['delivery_price'] as String,
  packagingAmount: json['packaging_amount'] as String,
  packagingLines: (json['packaging_lines'] as List<dynamic>)
      .map((e) => PackagingLines.fromJson(e as Map<String, dynamic>))
      .toList(),
  total: json['total'] as String,
  branchId: (json['branch_id'] as num).toInt(),
  minOrderAmount: json['min_order_amount'] as String,
  meetsMinOrder: json['meets_min_order'] as bool,
);

Map<String, dynamic> _$Data40ToJson(Data40 instance) => <String, dynamic>{
  'subtotal': instance.subtotal,
  'discount': instance.discount,
  'delivery_price': instance.deliveryPrice,
  'packaging_amount': instance.packagingAmount,
  'packaging_lines': instance.packagingLines,
  'total': instance.total,
  'branch_id': instance.branchId,
  'min_order_amount': instance.minOrderAmount,
  'meets_min_order': instance.meetsMinOrder,
};
