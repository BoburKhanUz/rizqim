// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'data467.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Data467 _$Data467FromJson(Map<String, dynamic> json) => Data467(
  branchId: (json['branch_id'] as num).toInt(),
  date: json['date'] as String,
  entries: (json['entries'] as List<dynamic>)
      .map((e) => Entries13.fromJson(e as Map<String, dynamic>))
      .toList(),
  summary: Summary20.fromJson(json['summary'] as Map<String, dynamic>),
);

Map<String, dynamic> _$Data467ToJson(Data467 instance) => <String, dynamic>{
  'branch_id': instance.branchId,
  'date': instance.date,
  'entries': instance.entries,
  'summary': instance.summary,
};
