// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'data104.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Data104 _$Data104FromJson(Map<String, dynamic> json) => Data104(
  branchId: (json['branch_id'] as num).toInt(),
  productIds: json['product_ids'] as List<dynamic>,
);

Map<String, dynamic> _$Data104ToJson(Data104 instance) => <String, dynamic>{
  'branch_id': instance.branchId,
  'product_ids': instance.productIds,
};
