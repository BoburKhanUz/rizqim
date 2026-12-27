// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'data126.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Data126 _$Data126FromJson(Map<String, dynamic> json) => Data126(
  branchId: (json['branch_id'] as num).toInt(),
  productIds: json['product_ids'] as List<dynamic>,
);

Map<String, dynamic> _$Data126ToJson(Data126 instance) => <String, dynamic>{
  'branch_id': instance.branchId,
  'product_ids': instance.productIds,
};
