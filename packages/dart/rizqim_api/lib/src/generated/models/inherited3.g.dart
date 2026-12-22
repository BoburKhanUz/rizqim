// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'inherited3.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Inherited3 _$Inherited3FromJson(Map<String, dynamic> json) => Inherited3(
  productId: (json['product_id'] as num).toInt(),
  versionNo: (json['version_no'] as num?)?.toInt(),
  batchConsumption: json['batch_consumption'] as String,
  unitCost: json['unit_cost'] as String?,
  status: json['status'] as String,
  missing: (json['missing'] as List<dynamic>)
      .map((e) => (e as num).toInt())
      .toList(),
);

Map<String, dynamic> _$Inherited3ToJson(Inherited3 instance) =>
    <String, dynamic>{
      'product_id': instance.productId,
      'version_no': instance.versionNo,
      'batch_consumption': instance.batchConsumption,
      'unit_cost': instance.unitCost,
      'status': instance.status,
      'missing': instance.missing,
    };
