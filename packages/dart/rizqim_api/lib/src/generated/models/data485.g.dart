// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'data485.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Data485 _$Data485FromJson(Map<String, dynamic> json) => Data485(
  branchId: (json['branch_id'] as num).toInt(),
  date: json['date'] as String,
  entries: (json['entries'] as List<dynamic>)
      .map((e) => Entries15.fromJson(e as Map<String, dynamic>))
      .toList(),
  summary: Summary20.fromJson(json['summary'] as Map<String, dynamic>),
);

Map<String, dynamic> _$Data485ToJson(Data485 instance) => <String, dynamic>{
  'branch_id': instance.branchId,
  'date': instance.date,
  'entries': instance.entries,
  'summary': instance.summary,
};
