// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'inherited.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Inherited _$InheritedFromJson(Map<String, dynamic> json) => Inherited(
  productId: (json['product_id'] as num).toInt(),
  versionNo: (json['version_no'] as num?)?.toInt(),
  batchConsumption: json['batch_consumption'] as String,
  unitCost: json['unit_cost'] as String?,
  status: json['status'] as String,
  missing: (json['missing'] as List<dynamic>)
      .map((e) => (e as num).toInt())
      .toList(),
);

Map<String, dynamic> _$InheritedToJson(Inherited instance) => <String, dynamic>{
  'product_id': instance.productId,
  'version_no': instance.versionNo,
  'batch_consumption': instance.batchConsumption,
  'unit_cost': instance.unitCost,
  'status': instance.status,
  'missing': instance.missing,
};
