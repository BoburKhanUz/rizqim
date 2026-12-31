// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'data101.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Data101 _$Data101FromJson(Map<String, dynamic> json) => Data101(
  branchId: (json['branch_id'] as num).toInt(),
  batches: (json['batches'] as List<dynamic>)
      .map((e) => Batches3.fromJson(e as Map<String, dynamic>))
      .toList(),
  lastYields: json['last_yields'] as List<dynamic>,
);

Map<String, dynamic> _$Data101ToJson(Data101 instance) => <String, dynamic>{
  'branch_id': instance.branchId,
  'batches': instance.batches,
  'last_yields': instance.lastYields,
};
