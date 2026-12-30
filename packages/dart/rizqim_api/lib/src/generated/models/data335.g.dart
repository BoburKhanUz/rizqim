// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'data335.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Data335 _$Data335FromJson(Map<String, dynamic> json) => Data335(
  branchId: (json['branch_id'] as num).toInt(),
  counts: (json['counts'] as List<dynamic>)
      .map((e) => Counts6.fromJson(e as Map<String, dynamic>))
      .toList(),
  nextCursor: json['next_cursor'] as String?,
);

Map<String, dynamic> _$Data335ToJson(Data335 instance) => <String, dynamic>{
  'branch_id': instance.branchId,
  'counts': instance.counts,
  'next_cursor': instance.nextCursor,
};
