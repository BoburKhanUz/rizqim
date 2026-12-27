// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'data288.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Data288 _$Data288FromJson(Map<String, dynamic> json) => Data288(
  branchId: (json['branch_id'] as num).toInt(),
  entries: (json['entries'] as List<dynamic>)
      .map((e) => Entries2.fromJson(e as Map<String, dynamic>))
      .toList(),
);

Map<String, dynamic> _$Data288ToJson(Data288 instance) => <String, dynamic>{
  'branch_id': instance.branchId,
  'entries': instance.entries,
};
