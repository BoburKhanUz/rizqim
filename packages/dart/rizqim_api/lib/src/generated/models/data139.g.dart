// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'data139.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Data139 _$Data139FromJson(Map<String, dynamic> json) => Data139(
  branchId: (json['branch_id'] as num).toInt(),
  productIds: json['product_ids'] as List<dynamic>,
);

Map<String, dynamic> _$Data139ToJson(Data139 instance) => <String, dynamic>{
  'branch_id': instance.branchId,
  'product_ids': instance.productIds,
};
