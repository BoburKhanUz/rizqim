// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'data88.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Data88 _$Data88FromJson(Map<String, dynamic> json) => Data88(
  branchId: (json['branch_id'] as num).toInt(),
  productIds: json['product_ids'] as List<dynamic>,
);

Map<String, dynamic> _$Data88ToJson(Data88 instance) => <String, dynamic>{
  'branch_id': instance.branchId,
  'product_ids': instance.productIds,
};
