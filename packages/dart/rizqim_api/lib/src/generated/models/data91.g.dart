// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'data91.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Data91 _$Data91FromJson(Map<String, dynamic> json) => Data91(
  branchId: (json['branch_id'] as num).toInt(),
  batches: (json['batches'] as List<dynamic>)
      .map((e) => Batches3.fromJson(e as Map<String, dynamic>))
      .toList(),
  lastYields: json['last_yields'] as List<dynamic>,
);

Map<String, dynamic> _$Data91ToJson(Data91 instance) => <String, dynamic>{
  'branch_id': instance.branchId,
  'batches': instance.batches,
  'last_yields': instance.lastYields,
};
