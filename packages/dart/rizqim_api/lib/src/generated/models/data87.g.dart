// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'data87.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Data87 _$Data87FromJson(Map<String, dynamic> json) => Data87(
  branchId: (json['branch_id'] as num).toInt(),
  batches: (json['batches'] as List<dynamic>)
      .map((e) => Batches3.fromJson(e as Map<String, dynamic>))
      .toList(),
);

Map<String, dynamic> _$Data87ToJson(Data87 instance) => <String, dynamic>{
  'branch_id': instance.branchId,
  'batches': instance.batches,
};
