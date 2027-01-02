// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'data362.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Data362 _$Data362FromJson(Map<String, dynamic> json) => Data362(
  branchId: (json['branch_id'] as num).toInt(),
  counts: (json['counts'] as List<dynamic>)
      .map((e) => Counts7.fromJson(e as Map<String, dynamic>))
      .toList(),
  nextCursor: json['next_cursor'] as String?,
);

Map<String, dynamic> _$Data362ToJson(Data362 instance) => <String, dynamic>{
  'branch_id': instance.branchId,
  'counts': instance.counts,
  'next_cursor': instance.nextCursor,
};
