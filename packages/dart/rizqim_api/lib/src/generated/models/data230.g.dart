// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'data230.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Data230 _$Data230FromJson(Map<String, dynamic> json) => Data230(
  branchId: (json['branch_id'] as num).toInt(),
  entries: (json['entries'] as List<dynamic>)
      .map((e) => Entries2.fromJson(e as Map<String, dynamic>))
      .toList(),
);

Map<String, dynamic> _$Data230ToJson(Data230 instance) => <String, dynamic>{
  'branch_id': instance.branchId,
  'entries': instance.entries,
};
