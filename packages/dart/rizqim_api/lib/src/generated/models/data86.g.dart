// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'data86.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Data86 _$Data86FromJson(Map<String, dynamic> json) => Data86(
  branchId: (json['branch_id'] as num).toInt(),
  batches: (json['batches'] as List<dynamic>)
      .map((e) => Batches3.fromJson(e as Map<String, dynamic>))
      .toList(),
);

Map<String, dynamic> _$Data86ToJson(Data86 instance) => <String, dynamic>{
  'branch_id': instance.branchId,
  'batches': instance.batches,
};
