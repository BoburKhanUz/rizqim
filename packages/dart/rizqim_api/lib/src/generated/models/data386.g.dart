// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'data386.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Data386 _$Data386FromJson(Map<String, dynamic> json) => Data386(
  branchId: (json['branch_id'] as num).toInt(),
  date: json['date'] as String,
  entries: (json['entries'] as List<dynamic>)
      .map((e) => Entries13.fromJson(e as Map<String, dynamic>))
      .toList(),
  summary: Summary17.fromJson(json['summary'] as Map<String, dynamic>),
);

Map<String, dynamic> _$Data386ToJson(Data386 instance) => <String, dynamic>{
  'branch_id': instance.branchId,
  'date': instance.date,
  'entries': instance.entries,
  'summary': instance.summary,
};
