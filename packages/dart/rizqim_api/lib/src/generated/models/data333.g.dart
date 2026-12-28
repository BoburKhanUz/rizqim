// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'data333.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Data333 _$Data333FromJson(Map<String, dynamic> json) => Data333(
  branchId: (json['branch_id'] as num).toInt(),
  entries: (json['entries'] as List<dynamic>)
      .map((e) => Entries4.fromJson(e as Map<String, dynamic>))
      .toList(),
);

Map<String, dynamic> _$Data333ToJson(Data333 instance) => <String, dynamic>{
  'branch_id': instance.branchId,
  'entries': instance.entries,
};
