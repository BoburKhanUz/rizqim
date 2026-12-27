// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'links2.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Links2 _$Links2FromJson(Map<String, dynamic> json) => Links2(
  productId: (json['product_id'] as num).toInt(),
  isCritical: json['is_critical'] as bool?,
);

Map<String, dynamic> _$Links2ToJson(Links2 instance) => <String, dynamic>{
  'product_id': instance.productId,
  'is_critical': instance.isCritical,
};
