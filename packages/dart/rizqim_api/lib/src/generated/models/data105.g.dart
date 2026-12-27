// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'data105.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Data105 _$Data105FromJson(Map<String, dynamic> json) => Data105(
  branchId: (json['branch_id'] as num).toInt(),
  productIds: json['product_ids'] as List<dynamic>,
);

Map<String, dynamic> _$Data105ToJson(Data105 instance) => <String, dynamic>{
  'branch_id': instance.branchId,
  'product_ids': instance.productIds,
};
