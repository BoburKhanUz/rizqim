// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'data325.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Data325 _$Data325FromJson(Map<String, dynamic> json) => Data325(
  branchId: (json['branch_id'] as num).toInt(),
  counts: (json['counts'] as List<dynamic>)
      .map((e) => Counts6.fromJson(e as Map<String, dynamic>))
      .toList(),
  nextCursor: json['next_cursor'] as String?,
);

Map<String, dynamic> _$Data325ToJson(Data325 instance) => <String, dynamic>{
  'branch_id': instance.branchId,
  'counts': instance.counts,
  'next_cursor': instance.nextCursor,
};
