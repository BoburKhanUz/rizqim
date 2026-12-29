// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'data319.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Data319 _$Data319FromJson(Map<String, dynamic> json) => Data319(
  branchId: (json['branch_id'] as num).toInt(),
  counts: (json['counts'] as List<dynamic>)
      .map((e) => Counts6.fromJson(e as Map<String, dynamic>))
      .toList(),
  nextCursor: json['next_cursor'] as String?,
);

Map<String, dynamic> _$Data319ToJson(Data319 instance) => <String, dynamic>{
  'branch_id': instance.branchId,
  'counts': instance.counts,
  'next_cursor': instance.nextCursor,
};
