// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'data508.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Data508 _$Data508FromJson(Map<String, dynamic> json) => Data508(
  branchId: (json['branch_id'] as num).toInt(),
  date: json['date'] as String,
  entries: (json['entries'] as List<dynamic>)
      .map((e) => Entries15.fromJson(e as Map<String, dynamic>))
      .toList(),
  summary: Summary20.fromJson(json['summary'] as Map<String, dynamic>),
);

Map<String, dynamic> _$Data508ToJson(Data508 instance) => <String, dynamic>{
  'branch_id': instance.branchId,
  'date': instance.date,
  'entries': instance.entries,
  'summary': instance.summary,
};
