// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'data322.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Data322 _$Data322FromJson(Map<String, dynamic> json) => Data322(
  branchId: (json['branch_id'] as num).toInt(),
  counts: (json['counts'] as List<dynamic>)
      .map((e) => Counts6.fromJson(e as Map<String, dynamic>))
      .toList(),
  nextCursor: json['next_cursor'] as String?,
);

Map<String, dynamic> _$Data322ToJson(Data322 instance) => <String, dynamic>{
  'branch_id': instance.branchId,
  'counts': instance.counts,
  'next_cursor': instance.nextCursor,
};
