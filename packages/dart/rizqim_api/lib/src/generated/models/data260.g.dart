// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'data260.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Data260 _$Data260FromJson(Map<String, dynamic> json) => Data260(
  branchId: (json['branch_id'] as num).toInt(),
  entries: (json['entries'] as List<dynamic>)
      .map((e) => Entries2.fromJson(e as Map<String, dynamic>))
      .toList(),
);

Map<String, dynamic> _$Data260ToJson(Data260 instance) => <String, dynamic>{
  'branch_id': instance.branchId,
  'entries': instance.entries,
};
