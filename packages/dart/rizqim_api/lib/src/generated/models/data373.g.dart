// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'data373.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Data373 _$Data373FromJson(Map<String, dynamic> json) => Data373(
  branchId: (json['branch_id'] as num).toInt(),
  entries: (json['entries'] as List<dynamic>)
      .map((e) => Entries4.fromJson(e as Map<String, dynamic>))
      .toList(),
);

Map<String, dynamic> _$Data373ToJson(Data373 instance) => <String, dynamic>{
  'branch_id': instance.branchId,
  'entries': instance.entries,
};
